<?php
/**
 * Un buono regalo venduto sul sito.
 *
 * Il valore spendibile vive nella regola carrello (CartRule) di PrestaShop con lo
 * stesso codice: quando il buono viene usato in parte, PrestaShop crea una nuova
 * regola con il residuo e codice "{codice}-2", "{codice}-3" e così via. Questa
 * riga tiene i dati del buono (ordine, destinatario, scadenza) e il legame con la
 * prima regola; il saldo si calcola sulla catena delle regole.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCard extends ObjectModel
{
    public const STATUS_ACTIVE = 'active';

    /** Emesso ma bloccato: l'importo pagato non torna e serve un controllo a mano. */
    public const STATUS_REVIEW = 'review';

    public const STATUS_CANCELLED = 'cancelled';

    public const MAX_NAME_LENGTH = 60;

    public const MAX_MESSAGE_LENGTH = 300;

    /** @var int */
    public $id_shop;

    /** @var int */
    public $id_order;

    /** @var int */
    public $id_order_detail;

    /** @var int Posizione del buono nella riga d'ordine (quantità 2 = indici 0 e 1). */
    public $line_index;

    /** @var int */
    public $id_customer;

    /** @var int */
    public $id_cart_rule;

    /** @var string */
    public $code;

    /** @var float */
    public $amount;

    /** @var int */
    public $id_currency;

    /** @var string */
    public $status;

    /** @var string Token segreto del link "personalizza e stampa". */
    public $token;

    /** @var string */
    public $recipient_name;

    /** @var string */
    public $sender_name;

    /** @var string */
    public $message;

    /** @var string */
    public $date_expire;

    /** @var string|null */
    public $date_sent;

    /** @var string|null Riferimento nel gestionale, per una futura sincronizzazione. */
    public $external_ref;

    /** @var string|null */
    public $date_external_sync;

    /** @var string */
    public $date_add;

    /** @var string */
    public $date_upd;

    public static $definition = [
        'table' => 'jpz_giftcard',
        'primary' => 'id_giftcard',
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_order' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_order_detail' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'line_index' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_customer' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_cart_rule' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'code' => ['type' => self::TYPE_STRING, 'validate' => 'isCleanHtml', 'required' => true, 'size' => 32],
            'amount' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice', 'required' => true],
            'id_currency' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'status' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 16],
            'token' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 64],
            'recipient_name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => self::MAX_NAME_LENGTH],
            'sender_name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => self::MAX_NAME_LENGTH],
            'message' => ['type' => self::TYPE_STRING, 'validate' => 'isCleanHtml', 'size' => self::MAX_MESSAGE_LENGTH],
            'date_expire' => ['type' => self::TYPE_DATE, 'validate' => 'isDate', 'required' => true],
            'date_sent' => ['type' => self::TYPE_DATE, 'validate' => 'isDate', 'allow_null' => true],
            'external_ref' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64, 'allow_null' => true],
            'date_external_sync' => ['type' => self::TYPE_DATE, 'validate' => 'isDate', 'allow_null' => true],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isExpired(): bool
    {
        return strtotime((string) $this->date_expire) < time();
    }
}
