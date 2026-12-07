<?php
/**
 * Testi rivolti al cliente (email, PDF, pagine) nella lingua dell'ordine.
 *
 * I testi sorgente sono in inglese, come chiede il sistema di traduzione di
 * PrestaShop; italiano e tedesco sono in translations/{locale}/.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardTexts
{
    public const DOMAIN = 'Modules.Jpzgiftcard.Shop';

    public static function trans(string $text, array $parameters, Language $language): string
    {
        return Context::getContext()->getTranslator()->trans($text, $parameters, self::DOMAIN, (string) $language->locale);
    }

    /**
     * Importo nel formato del negozio; con $compact gli importi tondi perdono
     * i decimali (100 € invece di 100,00 €), come sul PDF.
     */
    public static function formatPrice(float $amount, int $idCurrency, Language $language, bool $compact = false): string
    {
        $currency = new Currency($idCurrency);
        try {
            $formatted = Tools::getContextLocale(Context::getContext())->formatPrice($amount, (string) $currency->iso_code);
        } catch (Exception $e) {
            $formatted = number_format($amount, 2, ',', '.') . ' ' . $currency->sign;
        }

        if ($compact && abs($amount - round($amount)) < 0.005) {
            $formatted = (string) preg_replace('/[.,]00(?!\d)/', '', $formatted);
        }

        return $formatted;
    }

    public static function formatDate(string $date, Language $language): string
    {
        $format = (string) $language->date_format_lite ?: 'd/m/Y';

        return date($format, strtotime($date));
    }

    /**
     * Lingua in cui scrivere al cliente: quella dell'ordine se il modulo ha i
     * modelli email, altrimenti l'inglese o la lingua predefinita.
     */
    public static function languageForOrder(Order $order): Language
    {
        $candidates = [(int) $order->id_lang, (int) Language::getIdByIso('en'), (int) Configuration::get('PS_LANG_DEFAULT')];
        foreach ($candidates as $idLang) {
            if ($idLang <= 0) {
                continue;
            }
            $language = new Language($idLang);
            if (Validate::isLoadedObject($language) && is_dir(_PS_MODULE_DIR_ . 'jpz_giftcard/mails/' . $language->iso_code)) {
                return $language;
            }
        }

        return new Language((int) Configuration::get('PS_LANG_DEFAULT'));
    }
}
