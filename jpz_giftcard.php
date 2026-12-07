<?php
/**
 * Buoni regalo venduti online.
 *
 * Il cliente compra un prodotto virtuale "Buono regalo" (25, 50, 100, 150 €).
 * Quando l'ordine risulta pagato il modulo crea una regola carrello con un
 * codice casuale AP-XXXX-XXXX-XXXX, valida 12 mesi e spendibile in più volte,
 * e la manda al cliente con un PDF da regalare. Regole di sicurezza:
 * - il buono si compra da solo, senza altri prodotti nel carrello;
 * - nessun codice sconto o buono vale su un carrello che contiene un buono;
 * - se l'importo pagato non corrisponde al taglio il buono resta bloccato e
 *   va sbloccato a mano dal back office;
 * - ordine annullato o rimborsato: il buono, se mai usato, si disattiva.
 *
 * Per un futuro collegamento con il gestionale il modulo lancia gli hook
 * actionJpzGiftCardIssued e actionJpzGiftCardRedeemed e tiene i campi
 * external_ref / date_external_sync su ogni buono.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/GiftCardSettings.php';
require_once __DIR__ . '/classes/GiftCard.php';
require_once __DIR__ . '/classes/GiftCardRepository.php';
require_once __DIR__ . '/classes/GiftCardTexts.php';
require_once __DIR__ . '/classes/GiftCardPdf.php';
require_once __DIR__ . '/classes/GiftCardMailer.php';
require_once __DIR__ . '/classes/GiftCardIssuer.php';
require_once __DIR__ . '/classes/GiftCardCatalog.php';

class Jpz_Giftcard extends Module
{
    private const HOOKS = [
        'actionOrderStatusPostUpdate',
        'actionValidateOrder',
        'actionValidateCartRule',
        'actionCheckoutRender',
        'displayShoppingCart',
        'displayProductAdditionalInfo',
        'displayOrderConfirmation',
        'displayOrderDetail',
        'displayAdminOrderSide',
    ];

    public function __construct()
    {
        $this->name = 'jpz_giftcard';
        $this->tab = 'pricing_promotion';
        $this->version = '1.0.0';
        $this->author = 'Jacopo Zane';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('JPZ Buoni regalo', [], 'Modules.Jpzgiftcard.Admin');
        $this->description = $this->trans('Vende buoni regalo online: a pagamento confermato crea il codice, lo invia con il PDF da regalare e ne tiene il saldo.', [], 'Modules.Jpzgiftcard.Admin');
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => _PS_VERSION_];
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        return parent::install()
            && (new GiftCardRepository())->createTables()
            && Configuration::updateValue(GiftCardSettings::VALIDITY_MONTHS, GiftCardSettings::DEFAULT_VALIDITY_MONTHS)
            && Configuration::updateValue(GiftCardSettings::TAX_RULES_GROUP, 0)
            && $this->registerHook(self::HOOKS);
    }

    /**
     * Le tabelle dei buoni NON si cancellano: i buoni venduti sono soldi dei
     * clienti e le regole carrello restano valide anche senza il modulo.
     * Si tolgono solo le impostazioni; i prodotti vanno disattivati a mano.
     */
    public function uninstall(): bool
    {
        foreach ([GiftCardSettings::VALIDITY_MONTHS, GiftCardSettings::TAX_RULES_GROUP] as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /* ------------------------------------------------------------------ */
    /* Ordini                                                               */
    /* ------------------------------------------------------------------ */

    public function hookActionOrderStatusPostUpdate(array $params): void
    {
        $newStatus = $params['newOrderStatus'] ?? null;
        if (!$newStatus instanceof OrderState || GiftCardSettings::products() === []) {
            return;
        }

        $order = new Order((int) $params['id_order']);
        if (!Validate::isLoadedObject($order) || !$this->orderHasGiftCards($order)) {
            return;
        }

        $issuer = $this->issuer();
        if ((bool) $newStatus->paid) {
            foreach ($issuer->issueForOrder($order) as $giftCard) {
                Hook::exec('actionJpzGiftCardIssued', ['gift_card' => $giftCard, 'order' => $order]);
            }

            return;
        }

        $cancelStates = [(int) Configuration::get('PS_OS_CANCELED'), (int) Configuration::get('PS_OS_REFUND')];
        if (in_array((int) $newStatus->id, $cancelStates, true)) {
            foreach ($issuer->cancelForOrder($order) as $usedGiftCard) {
                PrestaShopLogger::addLog(
                    'jpz_giftcard: ordine annullato ma il buono ' . $usedGiftCard->code . ' è già stato usato, controllare a mano',
                    2,
                    null,
                    'Order',
                    (int) $order->id,
                    true
                );
            }
        }
    }

    public function hookActionValidateOrder(array $params): void
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order) {
            return;
        }

        foreach ($this->issuer()->recordRedemptions($order) as $usage) {
            Hook::exec('actionJpzGiftCardRedeemed', $usage + ['order' => $order]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Carrello                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Nessun codice sconto, buono o promozione automatica su un carrello che
     * contiene un buono regalo: il buono si paga sempre per intero.
     */
    public function hookActionValidateCartRule(array $params): void
    {
        $cart = $params['cart'] ?? null;
        if (!$cart instanceof Cart || !$this->cartComposition($cart)['gift']) {
            return;
        }

        $params['isValidatedByModules'] = false;
        $params['isValidatedByModulesError'] = $this->trans(
            'Discount codes and gift cards cannot be used to buy a gift card.',
            [],
            GiftCardTexts::DOMAIN
        );
    }

    /**
     * Il buono si compra da solo: con altri prodotti nel carrello il checkout
     * rimanda al carrello. Evita che il taglio del buono faccia scattare la
     * spedizione gratuita o le soglie delle promozioni sulle scarpe.
     */
    public function hookActionCheckoutRender(array $params): void
    {
        $cart = $this->context->cart;
        if (!$cart instanceof Cart || !$this->isMixedCart($cart)) {
            return;
        }

        // Il messaggio lo mostra il carrello (hookDisplayShoppingCart).
        Tools::redirect($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
    }

    public function hookDisplayShoppingCart(array $params): string
    {
        $cart = $this->context->cart;
        if (!$cart instanceof Cart) {
            return '';
        }

        $composition = $this->cartComposition($cart);
        if (!$composition['gift']) {
            return '';
        }

        $this->context->smarty->assign([
            'jpz_gc_mixed' => $composition['other'],
            'jpz_gc_message' => $composition['other']
                ? $this->mixedCartMessage()
                : $this->trans('Your gift card will be emailed to you with a printable PDF as soon as the payment is confirmed. Discount codes do not apply to gift cards.', [], GiftCardTexts::DOMAIN),
        ]);

        return $this->fetch('module:jpz_giftcard/views/templates/hook/cart_notice.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* Pagine del negozio                                                   */
    /* ------------------------------------------------------------------ */

    public function hookDisplayProductAdditionalInfo(array $params): string
    {
        $idProduct = (int) ($params['product']['id_product'] ?? 0);
        if (!GiftCardSettings::isGiftCardProduct($idProduct)) {
            return '';
        }

        $amounts = [];
        foreach (GiftCardSettings::products() as $id => $amount) {
            $product = new Product($id, false, (int) $this->context->language->id);
            if (!Validate::isLoadedObject($product) || !$product->active) {
                continue;
            }
            $amounts[] = [
                'amount' => GiftCardTexts::formatPrice($amount, (int) $this->context->currency->id, $this->context->language, true),
                'url' => $this->context->link->getProductLink($product),
                'current' => $id === $idProduct,
                'value' => $amount,
            ];
        }
        usort($amounts, fn (array $a, array $b) => $a['value'] <=> $b['value']);

        $this->context->smarty->assign([
            'jpz_gc_amounts' => $amounts,
            'jpz_gc_months' => GiftCardSettings::validityMonths(),
        ]);

        return $this->fetch('module:jpz_giftcard/views/templates/hook/product_info.tpl');
    }

    public function hookDisplayOrderConfirmation(array $params): string
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order || !$this->orderHasGiftCards($order)) {
            return '';
        }

        $this->context->smarty->assign([
            'jpz_gc_cards' => $this->presentCards($order),
        ]);

        return $this->fetch('module:jpz_giftcard/views/templates/hook/order_confirmation.tpl');
    }

    public function hookDisplayOrderDetail(array $params): string
    {
        $order = $params['order'] ?? new Order((int) Tools::getValue('id_order'));
        if (!$order instanceof Order
            || !Validate::isLoadedObject($order)
            || (int) $order->id_customer !== (int) $this->context->customer->id
            || !$this->orderHasGiftCards($order)
        ) {
            return '';
        }

        $this->context->smarty->assign([
            'jpz_gc_cards' => $this->presentCards($order),
        ]);

        return $this->fetch('module:jpz_giftcard/views/templates/hook/order_detail.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* Back office                                                          */
    /* ------------------------------------------------------------------ */

    public function hookDisplayAdminOrderSide(array $params): string
    {
        $order = new Order((int) ($params['id_order'] ?? 0));
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $repository = new GiftCardRepository();
        $issued = $repository->findByOrder((int) $order->id);
        $redeemed = Db::getInstance()->executeS(
            'SELECT g.`code`, u.`amount` FROM `' . _DB_PREFIX_ . 'jpz_giftcard_usage` u
            INNER JOIN `' . _DB_PREFIX_ . 'jpz_giftcard` g ON g.`id_giftcard` = u.`id_giftcard`
            WHERE u.`id_order` = ' . (int) $order->id
        ) ?: [];

        if ($issued === [] && $redeemed === [] && !$this->orderHasGiftCards($order)) {
            return '';
        }

        $cards = [];
        foreach ($issued as $giftCard) {
            $cards[] = [
                'code' => $giftCard->code,
                'amount' => (float) $giftCard->amount,
                'balance' => $repository->balance($giftCard),
                'status' => $giftCard->status,
            ];
        }

        $this->context->smarty->assign([
            'jpz_gc_cards' => $cards,
            'jpz_gc_redeemed' => $redeemed,
            'jpz_gc_admin_url' => $this->adminUrl(),
            'jpz_gc_paid' => (bool) $order->hasBeenPaid(),
            'jpz_gc_multipurpose' => GiftCardSettings::taxRulesGroupId() === 0,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/order_side.tpl');
    }

    public function getContent(): string
    {
        $output = $this->processAdminActions();
        if ($output === null) {
            return ''; // PDF già inviato al browser
        }

        $idShop = (int) $this->context->shop->id;
        $repository = new GiftCardRepository();
        $search = trim((string) Tools::getValue('jpz_gc_search'));

        $rows = $repository->search($idShop, $search);
        foreach ($rows as &$row) {
            $giftCard = new GiftCard((int) $row['id_giftcard']);
            $row['balance'] = $repository->balance($giftCard);
            $row['expired'] = $giftCard->isExpired();
        }
        unset($row);

        $detail = null;
        $idDetail = (int) Tools::getValue('jpz_gc_id');
        if ($idDetail > 0) {
            $giftCard = new GiftCard($idDetail);
            if (Validate::isLoadedObject($giftCard)) {
                $detail = [
                    'card' => $giftCard,
                    'balance' => $repository->balance($giftCard),
                    'chain' => $repository->cartRuleChain($giftCard),
                    'usages' => $repository->usages((int) $giftCard->id),
                    'order' => new Order((int) $giftCard->id_order),
                    'customer' => new Customer((int) $giftCard->id_customer),
                ];
            }
        }

        $products = [];
        foreach (GiftCardSettings::products() as $idProduct => $amount) {
            $product = new Product($idProduct, false, (int) $this->context->language->id);
            $products[] = [
                'id' => $idProduct,
                'amount' => $amount,
                'name' => Validate::isLoadedObject($product) ? $product->name : '(prodotto cancellato)',
                'active' => Validate::isLoadedObject($product) && $product->active,
                'price' => Validate::isLoadedObject($product) ? Product::getPriceStatic($idProduct, true, null, 2, null, false, false) : 0,
                'edit_url' => $this->context->link->getAdminLink('AdminProducts', true, ['id_product' => $idProduct, 'productId' => $idProduct]),
            ];
        }

        $this->context->smarty->assign([
            'jpz_gc_url' => $this->adminUrl(),
            'jpz_gc_months' => GiftCardSettings::validityMonths(),
            'jpz_gc_tax_group' => GiftCardSettings::taxRulesGroupId(),
            'jpz_gc_tax_groups' => TaxRulesGroup::getTaxRulesGroups(true),
            'jpz_gc_products' => $products,
            'jpz_gc_default_amounts' => implode(', ', GiftCardSettings::DEFAULT_AMOUNTS),
            'jpz_gc_totals' => $repository->totals($idShop),
            'jpz_gc_rows' => $rows,
            'jpz_gc_search' => $search,
            'jpz_gc_detail' => $detail,
        ]);

        return $output . $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * @return string|null messaggi da mostrare; null se la risposta è già stata inviata
     */
    private function processAdminActions(): ?string
    {
        $repository = new GiftCardRepository();
        $issuer = $this->issuer();
        $idGiftCard = (int) Tools::getValue('jpz_gc_id');

        if (Tools::getIsset('jpz_gc_pdf')) {
            $giftCard = new GiftCard((int) Tools::getValue('jpz_gc_pdf'));
            if (Validate::isLoadedObject($giftCard)) {
                $this->sendPdf($giftCard, GiftCardTexts::languageForOrder(new Order((int) $giftCard->id_order)));

                return null;
            }
        }

        if (Tools::isSubmit('submitJpzGcSettings')) {
            $months = (int) Tools::getValue('jpz_gc_months');
            $taxGroup = (int) Tools::getValue('jpz_gc_tax_group');
            if ($months < 1 || $months > 60) {
                return $this->displayError('La validità deve essere tra 1 e 60 mesi.');
            }
            if ($taxGroup !== 0 && !Validate::isLoadedObject(new TaxRulesGroup($taxGroup))) {
                return $this->displayError('Regola IVA non valida.');
            }
            Configuration::updateValue(GiftCardSettings::VALIDITY_MONTHS, $months);
            if ($taxGroup !== GiftCardSettings::taxRulesGroupId()) {
                Configuration::updateValue(GiftCardSettings::TAX_RULES_GROUP, $taxGroup);
                (new GiftCardCatalog())->applyTaxRulesGroup($taxGroup);
            }

            return $this->displayConfirmation('Impostazioni salvate. La validità vale per i buoni emessi da ora in poi.');
        }

        if (Tools::isSubmit('submitJpzGcCreateProducts')) {
            $amounts = array_filter(array_map('intval', explode(',', (string) Tools::getValue('jpz_gc_amounts'))));
            $before = count(GiftCardSettings::products());
            $products = (new GiftCardCatalog())->createProducts($amounts, GiftCardSettings::taxRulesGroupId());

            return $this->displayConfirmation(sprintf('Creati %d prodotti buono, disattivati: controllali e poi pubblicali.', count($products) - $before));
        }

        if (Tools::isSubmit('submitJpzGcPublish') || Tools::isSubmit('submitJpzGcUnpublish')) {
            $publish = Tools::isSubmit('submitJpzGcPublish');
            (new GiftCardCatalog())->setActive($publish);

            return $this->displayConfirmation($publish ? 'Buoni regalo pubblicati sul sito.' : 'Buoni regalo tolti dal sito. I buoni già venduti restano validi.');
        }

        $giftCard = $idGiftCard > 0 ? new GiftCard($idGiftCard) : null;
        if ($giftCard === null || !Validate::isLoadedObject($giftCard)) {
            return '';
        }

        if (Tools::isSubmit('submitJpzGcResend')) {
            return $this->mailerResult($this->mailer()->send($giftCard), 'Email inviata di nuovo al cliente.');
        }

        if (Tools::isSubmit('submitJpzGcApprove')) {
            return $this->mailerResult($issuer->approve($giftCard), 'Buono sbloccato e inviato al cliente.');
        }

        if (Tools::isSubmit('submitJpzGcCancel')) {
            return $issuer->cancel($giftCard)
                ? $this->displayConfirmation('Buono annullato: il codice non è più utilizzabile.')
                : $this->displayError('Il buono è già stato usato almeno una volta: non si annulla in automatico. Se serve, disattiva a mano la regola carrello con il saldo residuo.');
        }

        return '';
    }

    private function mailerResult(bool $ok, string $success): string
    {
        return $ok ? $this->displayConfirmation($success) : $this->displayError('Operazione non riuscita: controlla il registro (Parametri avanzati > Log).');
    }

    /* ------------------------------------------------------------------ */
    /* Servizi condivisi con il front controller                           */
    /* ------------------------------------------------------------------ */

    public function issuer(): GiftCardIssuer
    {
        return new GiftCardIssuer(new GiftCardRepository(), $this->mailer());
    }

    public function mailer(): GiftCardMailer
    {
        return new GiftCardMailer(new GiftCardPdf());
    }

    public function sendPdf(GiftCard $giftCard, Language $language): void
    {
        $pdf = new GiftCardPdf();
        $content = $pdf->render($giftCard, $language);

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $pdf->fileName($giftCard, $language) . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        echo $content;
        exit;
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array{gift: bool, other: bool}
     */
    private function cartComposition(Cart $cart): array
    {
        $composition = ['gift' => false, 'other' => false];
        if (!$cart->id) {
            return $composition;
        }

        $giftProducts = GiftCardSettings::products();
        if ($giftProducts === []) {
            return $composition;
        }

        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'cart_product` WHERE `id_cart` = ' . (int) $cart->id
        ) ?: [];
        foreach ($rows as $row) {
            if (isset($giftProducts[(int) $row['id_product']])) {
                $composition['gift'] = true;
            } else {
                $composition['other'] = true;
            }
        }

        return $composition;
    }

    private function isMixedCart(Cart $cart): bool
    {
        $composition = $this->cartComposition($cart);

        return $composition['gift'] && $composition['other'];
    }

    private function mixedCartMessage(): string
    {
        return $this->trans(
            'Gift cards must be bought in a separate order. Please remove either the gift card or the other products from your cart to continue.',
            [],
            GiftCardTexts::DOMAIN
        );
    }

    private function orderHasGiftCards(Order $order): bool
    {
        $giftProducts = GiftCardSettings::products();
        foreach ($order->getOrderDetailList() as $line) {
            if (isset($giftProducts[(int) $line['product_id']])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function presentCards(Order $order): array
    {
        $repository = new GiftCardRepository();
        $cards = [];
        foreach ($repository->findByOrder((int) $order->id) as $giftCard) {
            if (!$giftCard->isActive()) {
                continue;
            }
            $cards[] = [
                'code' => $giftCard->code,
                'amount' => Tools::getContextLocale($this->context)->formatPrice((float) $giftCard->amount, $this->context->currency->iso_code),
                'balance' => Tools::getContextLocale($this->context)->formatPrice($repository->balance($giftCard), $this->context->currency->iso_code),
                'expire' => Tools::displayDate((string) $giftCard->date_expire),
                'url' => $this->context->link->getModuleLink($this->name, 'card', ['t' => $giftCard->token], true),
            ];
        }

        return $cards;
    }

    private function adminUrl(): string
    {
        return $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
    }
}
