<?php
/**
 * Crea la categoria "Buoni regalo" e i prodotti virtuali dei tagli.
 *
 * I prodotti si creano dal back office del modulo, non all'installazione, e
 * nascono disattivati: si pubblicano dopo averli controllati.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GiftCardCatalog
{
    /** Quantità alta: i buoni non hanno giacenza reale e il gestionale non li conosce. */
    private const STOCK = 99999;

    private const TEXTS = [
        'it' => [
            'category' => 'Buoni regalo',
            'category_slug' => 'buoni-regalo',
            'category_description' => '<p>Il regalo giusto quando non sai che numero porta: un buono da spendere su tutto il sito, valido 12 mesi e utilizzabile in più volte.</p>',
            'name' => 'Buono regalo %d €',
            'slug' => 'buono-regalo-%d-euro',
            'short' => '<p>Buono regalo da %d €, da spendere su alprincipecalzature.it. Arriva per email con un PDF da stampare o inoltrare.</p>',
            'description' => '<p>Il buono arriva per email appena il pagamento è confermato: un codice da inserire nel carrello e un PDF elegante da stampare o inoltrare, con il nome di chi lo riceve e un tuo messaggio.</p><h3>Come funziona</h3><ul><li>Vale 12 mesi dalla data di acquisto.</li><li>Si può usare in più ordini fino a esaurimento del saldo.</li><li>Si spende su tutto il sito, anche sui prodotti in saldo.</li><li>Non è convertibile in denaro.</li><li>Per ora si può usare solo online, non nei negozi.</li></ul>',
        ],
        'en' => [
            'category' => 'Gift cards',
            'category_slug' => 'gift-cards',
            'category_description' => '<p>The right present when you don\'t know their size: a gift card to spend on the whole site, valid for 12 months and usable in more than one order.</p>',
            'name' => 'Gift card €%d',
            'slug' => 'gift-card-%d-euro',
            'short' => '<p>€%d gift card to spend on alprincipecalzature.it. Delivered by email with a PDF to print or forward.</p>',
            'description' => '<p>The gift card arrives by email as soon as payment is confirmed: a code to enter in the cart and a PDF to print or forward, with the recipient\'s name and your message.</p><h3>How it works</h3><ul><li>Valid for 12 months from purchase.</li><li>Can be used in more than one order until the balance runs out.</li><li>Valid on the whole site, sale items included.</li><li>Not redeemable for cash.</li><li>For now it can only be used online, not in our stores.</li></ul>',
        ],
        'de' => [
            'category' => 'Geschenkgutscheine',
            'category_slug' => 'geschenkgutscheine',
            'category_description' => '<p>Das passende Geschenk, wenn Sie die Schuhgröße nicht kennen: ein Gutschein für den ganzen Shop, 12 Monate gültig und in mehreren Bestellungen einlösbar.</p>',
            'name' => 'Geschenkgutschein %d €',
            'slug' => 'geschenkgutschein-%d-euro',
            'short' => '<p>Geschenkgutschein über %d €, einzulösen auf alprincipecalzature.it. Kommt per E-Mail mit einem PDF zum Ausdrucken oder Weiterleiten.</p>',
            'description' => '<p>Der Gutschein kommt per E-Mail, sobald die Zahlung bestätigt ist: ein Code für den Warenkorb und ein PDF zum Ausdrucken oder Weiterleiten, mit dem Namen der beschenkten Person und Ihrer Nachricht.</p><h3>So funktioniert es</h3><ul><li>12 Monate ab Kauf gültig.</li><li>In mehreren Bestellungen einlösbar, bis das Guthaben aufgebraucht ist.</li><li>Gilt für den ganzen Shop, auch für reduzierte Artikel.</li><li>Keine Barauszahlung.</li><li>Vorerst nur online einlösbar, nicht in unseren Geschäften.</li></ul>',
        ],
    ];

    /**
     * @param int[] $amounts
     *
     * @return array<int, float> prodotti creati: id => valore
     */
    public function createProducts(array $amounts, int $idTaxRulesGroup): array
    {
        $idCategory = $this->ensureCategory();
        $products = GiftCardSettings::products();

        foreach ($amounts as $amount) {
            $amount = (int) $amount;
            if ($amount <= 0 || in_array((float) $amount, $products, true)) {
                continue;
            }

            $product = new Product();
            $product->is_virtual = true;
            $product->reference = 'BUONO-' . $amount;
            $product->id_category_default = $idCategory;
            $product->id_tax_rules_group = $idTaxRulesGroup;
            $product->price = $this->priceTaxExcluded((float) $amount, $idTaxRulesGroup);
            $product->active = false;
            $product->visibility = 'both';
            $product->available_for_order = true;
            $product->show_price = true;
            $product->condition = 'new';
            $product->minimal_quantity = 1;
            $product->redirect_type = '404';

            foreach (Language::getLanguages(false) as $language) {
                $texts = $this->texts((string) $language['iso_code']);
                $idLang = (int) $language['id_lang'];
                $product->name[$idLang] = sprintf($texts['name'], $amount);
                $product->link_rewrite[$idLang] = sprintf($texts['slug'], $amount);
                $product->description_short[$idLang] = sprintf($texts['short'], $amount);
                $product->description[$idLang] = $texts['description'];
            }

            if (!$product->add()) {
                continue;
            }

            $product->addToCategories([$idCategory]);
            StockAvailable::setQuantity((int) $product->id, 0, self::STOCK);
            $this->addImage((int) $product->id, $amount);
            $products[(int) $product->id] = (float) $amount;
        }

        GiftCardSettings::saveProducts($products);

        return $products;
    }

    /**
     * Applica la regola IVA scelta ai prodotti buono, tenendo fermo il prezzo
     * IVA inclusa (il valore del buono).
     */
    public function applyTaxRulesGroup(int $idTaxRulesGroup): void
    {
        foreach (GiftCardSettings::products() as $idProduct => $amount) {
            $product = new Product($idProduct);
            if (!Validate::isLoadedObject($product)) {
                continue;
            }
            $product->id_tax_rules_group = $idTaxRulesGroup;
            $product->price = $this->priceTaxExcluded($amount, $idTaxRulesGroup);
            $product->update();
        }
    }

    public function setActive(bool $active): void
    {
        foreach (array_keys(GiftCardSettings::products()) as $idProduct) {
            $product = new Product($idProduct);
            if (Validate::isLoadedObject($product) && (bool) $product->active !== $active) {
                $product->active = $active;
                $product->update();
            }
        }

        $category = new Category((int) Configuration::get(GiftCardSettings::CATEGORY));
        if (Validate::isLoadedObject($category) && (bool) $category->active !== $active) {
            $category->active = $active;
            $category->update();
        }
    }

    private function ensureCategory(): int
    {
        $category = new Category((int) Configuration::get(GiftCardSettings::CATEGORY));
        if (Validate::isLoadedObject($category)) {
            return (int) $category->id;
        }

        $category = new Category();
        $category->id_parent = (int) Configuration::get('PS_HOME_CATEGORY');
        $category->active = false;
        foreach (Language::getLanguages(false) as $language) {
            $texts = $this->texts((string) $language['iso_code']);
            $idLang = (int) $language['id_lang'];
            $category->name[$idLang] = $texts['category'];
            $category->link_rewrite[$idLang] = $texts['category_slug'];
            $category->description[$idLang] = $texts['category_description'];
        }
        $category->add();
        Configuration::updateValue(GiftCardSettings::CATEGORY, (int) $category->id);

        return (int) $category->id;
    }

    private function priceTaxExcluded(float $amount, int $idTaxRulesGroup): float
    {
        if ($idTaxRulesGroup <= 0) {
            return $amount;
        }

        $address = Address::initialize(null);
        $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        $rate = (new TaxRulesTaxManager($address, $idTaxRulesGroup))->getTaxCalculator()->getTotalRate();

        return round($amount / (1 + $rate / 100), 6);
    }

    private function addImage(int $idProduct, int $amount): void
    {
        $source = _PS_MODULE_DIR_ . 'jpz_giftcard/views/img/products/buono-' . $amount . '.jpg';
        if (!is_file($source)) {
            return;
        }

        $image = new Image();
        $image->id_product = $idProduct;
        $image->position = 1;
        $image->cover = true;
        foreach (Language::getLanguages(false) as $language) {
            $image->legend[(int) $language['id_lang']] = sprintf($this->texts((string) $language['iso_code'])['name'], $amount);
        }
        if (!$image->add()) {
            return;
        }

        $path = $image->getPathForCreation();
        if (!ImageManager::resize($source, $path . '.jpg')) {
            $image->delete();

            return;
        }

        $formats = (new PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration(
            new PrestaShop\PrestaShop\Adapter\Configuration()
        ))->getGenerationFormats();

        foreach (ImageType::getImagesTypes('products') as $type) {
            foreach ($formats as $format) {
                ImageManager::resize(
                    $path . '.jpg',
                    $path . '-' . stripslashes($type['name']) . '.' . $format,
                    (int) $type['width'],
                    (int) $type['height'],
                    $format
                );
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function texts(string $isoCode): array
    {
        return self::TEXTS[$isoCode] ?? self::TEXTS['en'];
    }
}
