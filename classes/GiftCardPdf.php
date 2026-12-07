<?php
/**
 * PDF del buono da stampare o inoltrare: formato A5 orizzontale, una pagina.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardPdf
{
    private const FONT = 'dejavusans';

    private const INK = [26, 26, 26];

    private const MUTED = [110, 110, 110];

    private const LINE = [200, 200, 200];

    public function fileName(GiftCard $giftCard, Language $language): string
    {
        return Tools::str2url(GiftCardTexts::trans('Gift card', [], $language)) . '-' . $giftCard->code . '.pdf';
    }

    public function render(GiftCard $giftCard, Language $language): string
    {
        $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8', false);
        $pdf->SetCreator('Al Principe Calzature');
        $pdf->SetAuthor((string) Configuration::get('PS_SHOP_NAME'));
        $pdf->SetTitle(GiftCardTexts::trans('Gift card', [], $language) . ' ' . $giftCard->code);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(14, 12, 14);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $width = $pdf->getPageWidth();
        $height = $pdf->getPageHeight();
        $inner = $width - 28;

        // Cornice sottile
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect(7, 7, $width - 14, $height - 14);

        $y = 13;
        $logo = $this->logoPath();
        if ($logo !== null) {
            $pdf->Image($logo, ($width - 50) / 2, $y, 50, 16, '', '', '', true, 300, '', false, false, 0, 'CM');
            $y += 20;
        } else {
            $pdf->SetFont(self::FONT, 'B', 16);
            $pdf->SetTextColor(...self::INK);
            $pdf->SetXY(14, $y);
            $pdf->Cell($inner, 9, (string) Configuration::get('PS_SHOP_NAME'), 0, 1, 'C');
            $y += 13;
        }

        $pdf->SetFont(self::FONT, '', 10);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->setFontSpacing(0.8);
        $pdf->SetXY(14, $y);
        $pdf->Cell($inner, 6, mb_strtoupper(GiftCardTexts::trans('Gift card', [], $language)), 0, 1, 'C');
        $pdf->setFontSpacing(0);
        $y += 7;

        $pdf->SetFont(self::FONT, 'B', 40);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(14, $y);
        $pdf->Cell($inner, 15, GiftCardTexts::formatPrice((float) $giftCard->amount, (int) $giftCard->id_currency, $language, true), 0, 1, 'C');
        $y += 18;

        $names = [];
        if ((string) $giftCard->recipient_name !== '') {
            $names[] = GiftCardTexts::trans('For: %name%', ['%name%' => $giftCard->recipient_name], $language);
        }
        if ((string) $giftCard->sender_name !== '') {
            $names[] = GiftCardTexts::trans('From: %name%', ['%name%' => $giftCard->sender_name], $language);
        }
        if ($names !== []) {
            $pdf->SetFont(self::FONT, '', 11);
            $pdf->SetXY(14, $y);
            $pdf->Cell($inner, 6, implode('     ', $names), 0, 1, 'C');
            $y += 8;
        }

        if ((string) $giftCard->message !== '') {
            $pdf->SetFont(self::FONT, 'I', 10);
            $pdf->SetTextColor(...self::INK);
            $pdf->SetXY(30, $y);
            $pdf->MultiCell($width - 60, 5, '“' . $giftCard->message . '”', 0, 'C', false, 1, 30, $y, true, 0, false, true, 16, 'T', true);
            $y += 18;
        }

        // Riquadro del codice, ancorato in basso
        $boxY = max($y + 2, $height - 50);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(0.4);
        $pdf->Rect(($width - 110) / 2, $boxY, 110, 17);
        $pdf->SetFont(self::FONT, '', 8);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(14, $boxY + 1.5);
        $pdf->Cell($inner, 4, GiftCardTexts::trans('Code', [], $language), 0, 1, 'C');
        $pdf->SetFont('dejavusansmono', 'B', 17);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(14, $boxY + 6);
        $pdf->Cell($inner, 9, (string) $giftCard->code, 0, 1, 'C');

        $pdf->SetFont(self::FONT, '', 8);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(20, $boxY + 20);
        $pdf->MultiCell($width - 40, 4, GiftCardTexts::trans(
            'Valid until %date% on %site%. Enter the code in the cart at checkout. It can be used in more than one order until the balance runs out. Not redeemable for cash.',
            [
                '%date%' => GiftCardTexts::formatDate((string) $giftCard->date_expire, $language),
                '%site%' => $this->siteHost((int) $giftCard->id_shop),
            ],
            $language
        ), 0, 'C');

        return $pdf->Output('', 'S');
    }

    private function logoPath(): ?string
    {
        foreach (['PS_LOGO_INVOICE', 'PS_LOGO'] as $key) {
            $file = (string) Configuration::get($key);
            $path = _PS_IMG_DIR_ . $file;
            if ($file !== '' && is_file($path) && preg_match('/\.(jpe?g|png|gif)$/i', $file)) {
                return $path;
            }
        }

        return null;
    }

    private function siteHost(int $idShop): string
    {
        $shop = new Shop($idShop);

        return preg_replace('/^www\./', '', (string) $shop->domain_ssl ?: (string) $shop->domain);
    }
}
