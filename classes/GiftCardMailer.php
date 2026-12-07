<?php
/**
 * Email al cliente con il codice e il PDF del buono.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardMailer
{
    private const TEMPLATE = 'jpz_giftcard';

    private GiftCardPdf $pdf;

    public function __construct(GiftCardPdf $pdf)
    {
        $this->pdf = $pdf;
    }

    public function send(GiftCard $giftCard): bool
    {
        $order = new Order((int) $giftCard->id_order);
        $customer = new Customer((int) $giftCard->id_customer);
        if (!Validate::isLoadedObject($order) || !Validate::isLoadedObject($customer) || !$giftCard->isActive()) {
            return false;
        }

        $language = GiftCardTexts::languageForOrder($order);
        $link = Context::getContext()->link;

        $vars = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{order_name}' => $order->reference,
            '{giftcard_code}' => $giftCard->code,
            '{giftcard_amount}' => GiftCardTexts::formatPrice((float) $giftCard->amount, (int) $giftCard->id_currency, $language),
            '{giftcard_expire}' => GiftCardTexts::formatDate((string) $giftCard->date_expire, $language),
            '{giftcard_url}' => $link->getModuleLink('jpz_giftcard', 'card', ['t' => $giftCard->token], true, (int) $language->id, (int) $giftCard->id_shop),
        ];

        $attachment = [
            'content' => $this->pdf->render($giftCard, $language),
            'name' => $this->pdf->fileName($giftCard, $language),
            'mime' => 'application/pdf',
        ];

        $sent = Mail::send(
            (int) $language->id,
            self::TEMPLATE,
            GiftCardTexts::trans('Your %amount% gift card', ['%amount%' => $vars['{giftcard_amount}']], $language),
            $vars,
            (string) $customer->email,
            trim($customer->firstname . ' ' . $customer->lastname),
            null,
            null,
            $attachment,
            null,
            _PS_MODULE_DIR_ . 'jpz_giftcard/mails/',
            false,
            (int) $giftCard->id_shop
        );

        if ($sent) {
            $giftCard->date_sent = date('Y-m-d H:i:s');
            $giftCard->update();
        } else {
            PrestaShopLogger::addLog('jpz_giftcard: email non inviata per ' . $giftCard->code, 3, null, 'Order', (int) $order->id, true);
        }

        return (bool) $sent;
    }
}
