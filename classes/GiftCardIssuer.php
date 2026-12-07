<?php
/**
 * Emissione e annullamento dei buoni a partire dagli ordini.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardIssuer
{
    /** Alfabeto senza caratteri ambigui (0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Le regole dei buoni si applicano dopo gli sconti promozionali. */
    private const CART_RULE_PRIORITY = 100;

    private GiftCardRepository $repository;

    private GiftCardMailer $mailer;

    public function __construct(GiftCardRepository $repository, GiftCardMailer $mailer)
    {
        $this->repository = $repository;
        $this->mailer = $mailer;
    }

    /**
     * Crea i buoni di un ordine pagato. Si può chiamare più volte: le righe già
     * emesse vengono saltate.
     *
     * @return GiftCard[] buoni creati in questa chiamata
     */
    public function issueForOrder(Order $order): array
    {
        $giftProducts = GiftCardSettings::products();
        if ($giftProducts === []) {
            return [];
        }

        $issued = [];
        foreach ($order->getOrderDetailList() as $line) {
            $idProduct = (int) $line['product_id'];
            if (!isset($giftProducts[$idProduct])) {
                continue;
            }

            $amount = $giftProducts[$idProduct];
            $needsReview = $this->needsReview($order, $line, $amount);
            $quantity = max(0, (int) $line['product_quantity'] - (int) $line['product_quantity_refunded']);

            for ($index = 0; $index < $quantity; ++$index) {
                if ($this->repository->existsForLine((int) $line['id_order_detail'], $index)) {
                    continue;
                }

                $giftCard = $this->createGiftCard($order, (int) $line['id_order_detail'], $index, $amount, $needsReview);
                if ($giftCard === null) {
                    continue;
                }

                $issued[] = $giftCard;
                if ($giftCard->isActive()) {
                    $this->mailer->send($giftCard);
                }
            }
        }

        return $issued;
    }

    /**
     * Ordine annullato o rimborsato: spegne i buoni ancora intatti.
     *
     * @return GiftCard[] buoni già usati, che non si possono annullare in automatico
     */
    public function cancelForOrder(Order $order): array
    {
        $alreadyUsed = [];
        foreach ($this->repository->findByOrder((int) $order->id) as $giftCard) {
            if ($giftCard->status === GiftCard::STATUS_CANCELLED) {
                continue;
            }
            if (!$this->cancel($giftCard)) {
                $alreadyUsed[] = $giftCard;
            }
        }

        return $alreadyUsed;
    }

    /**
     * Annulla un buono se non è mai stato usato.
     */
    public function cancel(GiftCard $giftCard): bool
    {
        if ($this->repository->hasUsages((int) $giftCard->id)) {
            return false;
        }

        $this->setChainActive($giftCard, false);
        $giftCard->status = GiftCard::STATUS_CANCELLED;

        return (bool) $giftCard->update();
    }

    /**
     * Sblocca un buono messo in verifica e lo invia al cliente.
     */
    public function approve(GiftCard $giftCard): bool
    {
        if ($giftCard->status !== GiftCard::STATUS_REVIEW) {
            return false;
        }

        $this->setChainActive($giftCard, true);
        $giftCard->status = GiftCard::STATUS_ACTIVE;
        if (!$giftCard->update()) {
            return false;
        }

        return $this->mailer->send($giftCard);
    }

    /**
     * Registra quanto di ogni buono è stato speso in un ordine.
     *
     * @return array<int, array{gift_card: GiftCard, amount: float}>
     */
    public function recordRedemptions(Order $order): array
    {
        $usages = [];
        foreach ($order->getCartRules() as $orderCartRule) {
            $cartRule = new CartRule((int) $orderCartRule['id_cart_rule']);
            if (!Validate::isLoadedObject($cartRule) || $cartRule->code === '') {
                continue;
            }

            $giftCard = $this->repository->findByCode((string) $cartRule->code);
            if ($giftCard === null) {
                continue;
            }

            $amount = (float) $orderCartRule['value'];
            if ($this->repository->recordUsage((int) $giftCard->id, (int) $order->id, (int) $cartRule->id, $amount)) {
                $usages[] = ['gift_card' => $giftCard, 'amount' => $amount];
            }
        }

        return $usages;
    }

    public static function generateCode(): string
    {
        $groups = [];
        for ($group = 0; $group < 3; ++$group) {
            $chars = '';
            for ($i = 0; $i < 4; ++$i) {
                $chars .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $groups[] = $chars;
        }

        return GiftCardSettings::CODE_PREFIX . '-' . implode('-', $groups);
    }

    /**
     * Il buono vale il taglio nominale solo se è stato pagato per intero: se
     * all'ordine è stato applicato uno sconto (o il prezzo del prodotto è stato
     * cambiato) il buono resta bloccato finché non lo si controlla dal back office.
     *
     * @param array<string, mixed> $line
     */
    private function needsReview(Order $order, array $line, float $amount): bool
    {
        if ((float) $line['unit_price_tax_incl'] + 0.01 < $amount) {
            return true;
        }

        return (float) $order->total_discounts_tax_incl > 0;
    }

    private function createGiftCard(Order $order, int $idOrderDetail, int $index, float $amount, bool $needsReview): ?GiftCard
    {
        $expire = (new DateTimeImmutable('today 23:59:59'))
            ->modify('+' . GiftCardSettings::validityMonths() . ' months');

        // La riga si salva prima della regola carrello: la chiave unica
        // (id_order_detail, line_index) evita doppioni se due cambi di stato
        // arrivano insieme.
        $giftCard = new GiftCard();
        $giftCard->id_shop = (int) $order->id_shop;
        $giftCard->id_order = (int) $order->id;
        $giftCard->id_order_detail = $idOrderDetail;
        $giftCard->line_index = $index;
        $giftCard->id_customer = (int) $order->id_customer;
        $giftCard->id_cart_rule = 0;
        $giftCard->amount = $amount;
        $giftCard->id_currency = (int) $order->id_currency;
        $giftCard->status = $needsReview ? GiftCard::STATUS_REVIEW : GiftCard::STATUS_ACTIVE;
        $giftCard->token = bin2hex(random_bytes(32));
        $giftCard->date_expire = $expire->format('Y-m-d H:i:s');

        $saved = false;
        for ($attempt = 0; $attempt < 5 && !$saved; ++$attempt) {
            $giftCard->code = self::generateCode();
            if ($this->codeIsTaken($giftCard->code)) {
                continue;
            }
            try {
                $saved = (bool) $giftCard->add();
            } catch (PrestaShopDatabaseException $e) {
                if ($this->repository->existsForLine($idOrderDetail, $index)) {
                    return null;
                }
            }
        }
        if (!$saved) {
            PrestaShopLogger::addLog('jpz_giftcard: buono non creato per la riga ' . $idOrderDetail, 3, null, 'Order', (int) $order->id, true);

            return null;
        }

        $cartRule = $this->createCartRule($giftCard, $order);
        if ($cartRule === null) {
            $giftCard->delete();
            PrestaShopLogger::addLog('jpz_giftcard: regola carrello non creata per ' . $giftCard->code, 3, null, 'Order', (int) $order->id, true);

            return null;
        }

        $giftCard->id_cart_rule = (int) $cartRule->id;
        $giftCard->update();

        return $giftCard;
    }

    private function createCartRule(GiftCard $giftCard, Order $order): ?CartRule
    {
        $cartRule = new CartRule();
        foreach (Language::getLanguages(false) as $language) {
            $cartRule->name[(int) $language['id_lang']] = $this->cartRuleName((string) $language['iso_code']);
        }
        $cartRule->description = 'Buono regalo venduto con l\'ordine ' . $order->reference;
        $cartRule->code = $giftCard->code;
        $cartRule->id_customer = 0;
        $cartRule->date_from = date('Y-m-d H:i:s');
        $cartRule->date_to = $giftCard->date_expire;
        $cartRule->quantity = 1;
        $cartRule->quantity_per_user = 1;
        $cartRule->priority = self::CART_RULE_PRIORITY;
        $cartRule->partial_use = 1;
        $cartRule->highlight = 0;
        $cartRule->minimum_amount = 0;
        $cartRule->free_shipping = 0;
        $cartRule->reduction_percent = 0;
        $cartRule->reduction_amount = (float) $giftCard->amount;
        $cartRule->reduction_tax = 1;
        $cartRule->reduction_currency = (int) $giftCard->id_currency;
        $cartRule->reduction_product = 0;
        $cartRule->cart_rule_restriction = 0;
        $cartRule->active = $giftCard->isActive() ? 1 : 0;

        return $cartRule->add() ? $cartRule : null;
    }

    private function cartRuleName(string $isoCode): string
    {
        return match ($isoCode) {
            'it' => 'Buono regalo',
            'de' => 'Geschenkgutschein',
            default => 'Gift card',
        };
    }

    private function codeIsTaken(string $code): bool
    {
        return (bool) CartRule::getIdByCode($code) || $this->repository->findByCode($code) !== null;
    }

    private function setChainActive(GiftCard $giftCard, bool $active): void
    {
        foreach ($this->repository->cartRuleChain($giftCard) as $rule) {
            $cartRule = new CartRule((int) $rule['id_cart_rule']);
            if (Validate::isLoadedObject($cartRule) && (bool) $cartRule->active !== $active) {
                $cartRule->active = $active;
                $cartRule->update();
            }
        }
    }
}
