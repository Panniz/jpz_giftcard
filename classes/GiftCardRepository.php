<?php
/**
 * Tabelle del modulo e letture su buoni, saldi e utilizzi.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardRepository
{
    private const TABLE = 'jpz_giftcard';

    private const USAGE_TABLE = 'jpz_giftcard_usage';

    /** Formato dei codici emessi: AP-XXXX-XXXX-XXXX, più "-n" per i residui. */
    private const CODE_PATTERN = '/^(AP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4})(?:-\d+)?$/';

    private Db $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?? Db::getInstance();
    }

    public function createTables(): bool
    {
        $engine = _MYSQL_ENGINE_;
        $prefix = _DB_PREFIX_;

        return $this->db->execute(
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . self::TABLE . "` (
                `id_giftcard` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_shop` INT UNSIGNED NOT NULL,
                `id_order` INT UNSIGNED NOT NULL,
                `id_order_detail` INT UNSIGNED NOT NULL,
                `line_index` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `id_customer` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_cart_rule` INT UNSIGNED NOT NULL DEFAULT 0,
                `code` VARCHAR(32) NOT NULL,
                `amount` DECIMAL(20,6) NOT NULL,
                `id_currency` INT UNSIGNED NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `token` CHAR(64) NOT NULL,
                `recipient_name` VARCHAR(60) NULL,
                `sender_name` VARCHAR(60) NULL,
                `message` VARCHAR(300) NULL,
                `date_expire` DATETIME NOT NULL,
                `date_sent` DATETIME NULL,
                `external_ref` VARCHAR(64) NULL,
                `date_external_sync` DATETIME NULL,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_giftcard`),
                UNIQUE KEY `code` (`code`),
                UNIQUE KEY `token` (`token`),
                UNIQUE KEY `order_line` (`id_order_detail`, `line_index`),
                KEY `id_order` (`id_order`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ) && $this->db->execute(
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . self::USAGE_TABLE . "` (
                `id_giftcard_usage` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_giftcard` INT UNSIGNED NOT NULL,
                `id_order` INT UNSIGNED NOT NULL,
                `id_cart_rule` INT UNSIGNED NOT NULL,
                `amount` DECIMAL(20,6) NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_giftcard_usage`),
                UNIQUE KEY `order_rule` (`id_order`, `id_cart_rule`),
                KEY `id_giftcard` (`id_giftcard`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function dropTables(): bool
    {
        return $this->db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::USAGE_TABLE . '`')
            && $this->db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /**
     * Codice del buono da cui nasce una regola carrello (anche un residuo "-2").
     */
    public static function baseCode(string $cartRuleCode): ?string
    {
        return preg_match(self::CODE_PATTERN, strtoupper(trim($cartRuleCode)), $matches) ? $matches[1] : null;
    }

    public function findByCode(string $code): ?GiftCard
    {
        $baseCode = self::baseCode($code);
        if ($baseCode === null) {
            return null;
        }

        return $this->load((int) $this->db->getValue(
            'SELECT `id_giftcard` FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE `code` = '" . pSQL($baseCode) . "'"
        ));
    }

    public function findByToken(string $token): ?GiftCard
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        return $this->load((int) $this->db->getValue(
            'SELECT `id_giftcard` FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE `token` = '" . pSQL($token) . "'"
        ));
    }

    /**
     * @return GiftCard[]
     */
    public function findByOrder(int $idOrder): array
    {
        $ids = $this->db->executeS(
            'SELECT `id_giftcard` FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `id_order` = ' . $idOrder . ' ORDER BY `id_order_detail`, `line_index`'
        ) ?: [];

        return array_values(array_filter(array_map(
            fn (array $row) => $this->load((int) $row['id_giftcard']),
            $ids
        )));
    }

    public function existsForLine(int $idOrderDetail, int $lineIndex): bool
    {
        return (bool) $this->db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `id_order_detail` = ' . $idOrderDetail . ' AND `line_index` = ' . $lineIndex
        );
    }

    /**
     * Regole carrello del buono: la prima e i residui creati da PrestaShop.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cartRuleChain(GiftCard $giftCard): array
    {
        $code = pSQL((string) $giftCard->code);
        $likeCode = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $code);

        return $this->db->executeS(
            'SELECT `id_cart_rule`, `code`, `reduction_amount`, `quantity`, `active`, `date_to`, `date_add`
            FROM `' . _DB_PREFIX_ . "cart_rule`
            WHERE `code` = '" . $code . "' OR `code` LIKE '" . $likeCode . "-%'
            ORDER BY `id_cart_rule`"
        ) ?: [];
    }

    /**
     * Saldo ancora spendibile: la regola della catena che ha ancora un utilizzo.
     */
    public function balance(GiftCard $giftCard): float
    {
        if (!$giftCard->isActive() || $giftCard->isExpired()) {
            return 0.0;
        }

        $balance = 0.0;
        foreach ($this->cartRuleChain($giftCard) as $rule) {
            if ((int) $rule['active'] === 1 && (int) $rule['quantity'] > 0 && strtotime((string) $rule['date_to']) > time()) {
                $balance += (float) $rule['reduction_amount'];
            }
        }

        return round($balance, 2);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function usages(int $idGiftCard): array
    {
        return $this->db->executeS(
            'SELECT u.`id_order`, u.`amount`, u.`date_add`, o.`reference`
            FROM `' . _DB_PREFIX_ . self::USAGE_TABLE . '` u
            LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = u.`id_order`
            WHERE u.`id_giftcard` = ' . $idGiftCard . '
            ORDER BY u.`date_add`'
        ) ?: [];
    }

    public function hasUsages(int $idGiftCard): bool
    {
        return (bool) $this->db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . self::USAGE_TABLE . '` WHERE `id_giftcard` = ' . $idGiftCard
        );
    }

    public function recordUsage(int $idGiftCard, int $idOrder, int $idCartRule, float $amount): bool
    {
        return $this->db->insert(
            self::USAGE_TABLE,
            [
                'id_giftcard' => $idGiftCard,
                'id_order' => $idOrder,
                'id_cart_rule' => $idCartRule,
                'amount' => $amount,
                'date_add' => date('Y-m-d H:i:s'),
            ],
            false,
            true,
            Db::INSERT_IGNORE
        );
    }

    /**
     * Elenco per il back office, dal più recente.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idShop, string $query, int $limit = 100): array
    {
        $where = 'g.`id_shop` = ' . $idShop;
        $query = trim($query);
        if ($query !== '') {
            $like = pSQL(str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $query));
            $where .= " AND (g.`code` LIKE '%" . $like . "%'
                OR o.`reference` LIKE '%" . $like . "%'
                OR c.`email` LIKE '%" . $like . "%'
                OR c.`lastname` LIKE '%" . $like . "%'
                OR g.`recipient_name` LIKE '%" . $like . "%')";
        }

        return $this->db->executeS(
            'SELECT g.`id_giftcard`, g.`code`, g.`amount`, g.`status`, g.`date_add`, g.`date_expire`, g.`date_sent`,
                g.`recipient_name`, g.`id_order`, o.`reference`, c.`firstname`, c.`lastname`, c.`email`
            FROM `' . _DB_PREFIX_ . self::TABLE . '` g
            LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = g.`id_order`
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = g.`id_customer`
            WHERE ' . $where . '
            ORDER BY g.`id_giftcard` DESC
            LIMIT ' . max(1, $limit)
        ) ?: [];
    }

    /**
     * Totali per il riepilogo del back office.
     *
     * @return array{count: int, issued: float, redeemed: float}
     */
    public function totals(int $idShop): array
    {
        $row = $this->db->getRow(
            'SELECT COUNT(*) AS `count`, COALESCE(SUM(`amount`), 0) AS `issued`
            FROM `' . _DB_PREFIX_ . self::TABLE . "`
            WHERE `id_shop` = " . $idShop . " AND `status` = '" . pSQL(GiftCard::STATUS_ACTIVE) . "'"
        ) ?: ['count' => 0, 'issued' => 0];

        $redeemed = (float) $this->db->getValue(
            'SELECT COALESCE(SUM(u.`amount`), 0)
            FROM `' . _DB_PREFIX_ . self::USAGE_TABLE . '` u
            INNER JOIN `' . _DB_PREFIX_ . self::TABLE . '` g ON g.`id_giftcard` = u.`id_giftcard`
            WHERE g.`id_shop` = ' . $idShop
        );

        return [
            'count' => (int) $row['count'],
            'issued' => round((float) $row['issued'], 2),
            'redeemed' => round($redeemed, 2),
        ];
    }

    private function load(int $id): ?GiftCard
    {
        if ($id <= 0) {
            return null;
        }
        $giftCard = new GiftCard($id);

        return Validate::isLoadedObject($giftCard) ? $giftCard : null;
    }
}
