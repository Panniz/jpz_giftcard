<?php
/**
 * Impostazioni del modulo, salvate in Configuration.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardSettings
{
    /** Mesi di validità del buono dalla data di emissione. */
    public const VALIDITY_MONTHS = 'JPZ_GC_VALIDITY_MONTHS';

    /** Prodotti buono regalo: JSON {"id_prodotto": valore_in_euro}. */
    public const PRODUCTS = 'JPZ_GC_PRODUCTS';

    /** Categoria "Buoni regalo" creata dal modulo. */
    public const CATEGORY = 'JPZ_GC_CATEGORY';

    /**
     * Regola IVA dei prodotti buono: 0 = nessuna IVA alla vendita (buono
     * multiuso, art. 6-quater DPR 633/72), altrimenti l'IVA della merce
     * (buono monouso, IVA alla vendita). Decide il commercialista.
     */
    public const TAX_RULES_GROUP = 'JPZ_GC_TAX_RULES_GROUP';

    public const DEFAULT_VALIDITY_MONTHS = 12;

    /** Tagli proposti alla creazione dei prodotti. */
    public const DEFAULT_AMOUNTS = [25, 50, 100, 150];

    /** Prefisso dei codici: serve al gestionale e al commercialista per riconoscerli. */
    public const CODE_PREFIX = 'AP';

    public static function validityMonths(): int
    {
        $months = (int) Configuration::get(self::VALIDITY_MONTHS);

        return $months > 0 ? $months : self::DEFAULT_VALIDITY_MONTHS;
    }

    /**
     * @return array<int, float> id prodotto => valore nominale
     */
    public static function products(): array
    {
        $decoded = json_decode((string) Configuration::get(self::PRODUCTS), true);
        if (!is_array($decoded)) {
            return [];
        }

        $products = [];
        foreach ($decoded as $idProduct => $amount) {
            if ((int) $idProduct > 0 && (float) $amount > 0) {
                $products[(int) $idProduct] = (float) $amount;
            }
        }

        return $products;
    }

    /**
     * @param array<int, float> $products
     */
    public static function saveProducts(array $products): bool
    {
        $clean = [];
        foreach ($products as $idProduct => $amount) {
            $clean[(string) (int) $idProduct] = round((float) $amount, 2);
        }

        return Configuration::updateValue(self::PRODUCTS, json_encode($clean));
    }

    public static function isGiftCardProduct(int $idProduct): bool
    {
        return isset(self::products()[$idProduct]);
    }

    public static function amountOf(int $idProduct): ?float
    {
        return self::products()[$idProduct] ?? null;
    }

    public static function taxRulesGroupId(): int
    {
        return (int) Configuration::get(self::TAX_RULES_GROUP);
    }

    public static function allKeys(): array
    {
        return [self::VALIDITY_MONTHS, self::PRODUCTS, self::CATEGORY, self::TAX_RULES_GROUP];
    }
}
