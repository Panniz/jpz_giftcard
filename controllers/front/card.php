<?php
/**
 * Pagina "personalizza e stampa" del buono, raggiunta dal link nell'email.
 *
 * L'accesso è dato dal token casuale a 256 bit del buono (come il codice
 * stesso, chi ha il link ha il buono). Permette di scrivere il nome di chi lo
 * riceve, chi lo regala e un messaggio, e di scaricare il PDF aggiornato.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Jpz_GiftcardCardModuleFrontController extends ModuleFrontController
{
    /** @var Jpz_Giftcard */
    public $module;

    private ?GiftCard $giftCard = null;

    public function init(): void
    {
        parent::init();
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');

        $giftCard = (new GiftCardRepository())->findByToken((string) Tools::getValue('t'));
        $this->giftCard = ($giftCard !== null && $giftCard->isActive()) ? $giftCard : null;
    }

    public function postProcess(): void
    {
        if ($this->giftCard === null) {
            return;
        }

        if (Tools::getValue('action') === 'pdf') {
            $this->module->sendPdf($this->giftCard, $this->context->language);
        }

        if (!Tools::isSubmit('submitGiftCardPersonalize')) {
            return;
        }

        $recipient = $this->cleanText((string) Tools::getValue('recipient_name'), GiftCard::MAX_NAME_LENGTH);
        $sender = $this->cleanText((string) Tools::getValue('sender_name'), GiftCard::MAX_NAME_LENGTH);
        $message = $this->cleanText((string) Tools::getValue('message'), GiftCard::MAX_MESSAGE_LENGTH, true);

        foreach ([$recipient, $sender] as $name) {
            if ($name !== '' && !Validate::isGenericName($name)) {
                $this->errors[] = $this->trans('Names cannot contain these characters: < > = { }', [], GiftCardTexts::DOMAIN);

                return;
            }
        }

        $this->giftCard->recipient_name = $recipient;
        $this->giftCard->sender_name = $sender;
        $this->giftCard->message = $message;
        if ($this->giftCard->update()) {
            $this->success[] = $this->trans('Saved. Download the PDF to print or forward it.', [], GiftCardTexts::DOMAIN);
        } else {
            $this->errors[] = $this->trans('Could not save, please try again.', [], GiftCardTexts::DOMAIN);
        }
    }

    public function initContent(): void
    {
        parent::initContent();

        if ($this->giftCard === null) {
            header('HTTP/1.1 404 Not Found');
            $this->context->smarty->assign(['jpz_gc_card' => null]);
            $this->setTemplate('module:jpz_giftcard/views/templates/front/card.tpl');

            return;
        }

        $locale = Tools::getContextLocale($this->context);
        $currency = new Currency((int) $this->giftCard->id_currency);
        $token = (string) $this->giftCard->token;

        $this->context->smarty->assign([
            'jpz_gc_card' => [
                'code' => $this->giftCard->code,
                'amount' => $locale->formatPrice((float) $this->giftCard->amount, (string) $currency->iso_code),
                'balance' => $locale->formatPrice((new GiftCardRepository())->balance($this->giftCard), (string) $currency->iso_code),
                'expire' => Tools::displayDate((string) $this->giftCard->date_expire),
                'expired' => $this->giftCard->isExpired(),
                'recipient_name' => (string) $this->giftCard->recipient_name,
                'sender_name' => (string) $this->giftCard->sender_name,
                'message' => (string) $this->giftCard->message,
            ],
            'jpz_gc_form_url' => $this->context->link->getModuleLink($this->module->name, 'card', ['t' => $token], true),
            'jpz_gc_pdf_url' => $this->context->link->getModuleLink($this->module->name, 'card', ['t' => $token, 'action' => 'pdf'], true),
            'jpz_gc_max_name' => GiftCard::MAX_NAME_LENGTH,
            'jpz_gc_max_message' => GiftCard::MAX_MESSAGE_LENGTH,
        ]);

        $this->setTemplate('module:jpz_giftcard/views/templates/front/card.tpl');
    }

    public function getTemplateVarPage(): array
    {
        $page = parent::getTemplateVarPage();
        $page['meta']['robots'] = 'noindex,nofollow';
        $page['meta']['title'] = $this->trans('Your gift card', [], GiftCardTexts::DOMAIN);

        return $page;
    }

    public function getBreadcrumbLinks(): array
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->trans('Gift card', [], GiftCardTexts::DOMAIN),
            'url' => '',
        ];

        return $breadcrumb;
    }

    private function cleanText(string $value, int $maxLength, bool $multiline = false): string
    {
        $value = strip_tags($value);
        $value = $multiline
            ? preg_replace("/[^\\P{C}\n]+/u", '', str_replace("\r", '', $value))
            : preg_replace('/\p{C}+/u', ' ', $value);
        $value = trim(preg_replace('/[ \t]+/', ' ', (string) $value));

        return mb_substr($value, 0, $maxLength);
    }
}
