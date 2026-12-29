<?php

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Bundle\Model\Product\Type as Bundle;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Model\Store;

/**
 * The product facts the Product JSON-LD prints, for a given product and store view: mapped attribute
 * text (description, brand, gtin, mpn) and the guest price as the product page shows it. Shared with
 * other outputs, such as a product feed, so they print the same values as the page markup.
 */
class ProductFacts
{
    public const DESCRIPTION_MAX_LENGTH = 5000;

    public function __construct(
        private readonly Config $config,
        private readonly GuestPrice $guestPrice,
        private readonly DisplayPrice $displayPrice
    ) {
    }

    /**
     * The mapped description attribute as plain text, cut to the schema.org limit.
     *
     * @param Product $product
     * @param Store $store
     * @return string
     */
    public function description(Product $product, Store $store): string
    {
        $text = $this->attributeText($product, $this->config->getDescriptionAttribute((int) $store->getId()));

        return mb_substr($text, 0, self::DESCRIPTION_MAX_LENGTH);
    }

    /**
     * @param Product $product
     * @param Store $store
     * @return string the mapped brand, empty when unmapped or unset
     */
    public function brand(Product $product, Store $store): string
    {
        return $this->attributeText($product, $this->config->getBrandAttribute((int) $store->getId()));
    }

    /**
     * @param Product $product
     * @param Store $store
     * @return string the mapped gtin, empty when unmapped or unset
     */
    public function gtin(Product $product, Store $store): string
    {
        return $this->attributeText($product, $this->config->getGtinAttribute((int) $store->getId()));
    }

    /**
     * @param Product $product
     * @param Store $store
     * @return string the mapped mpn, empty when unmapped or unset
     */
    public function mpn(Product $product, Store $store): string
    {
        return $this->attributeText($product, $this->config->getMpnAttribute((int) $store->getId()));
    }

    /**
     * The guest index prices of several products on the store view's website, base currency, keyed by
     * product id. A product without an index row has no key.
     *
     * @param list<Product> $products
     * @param Store $store
     * @return array<int, float>
     */
    public function guestPrices(array $products, Store $store): array
    {
        $ids = array_map(static fn (Product $product): int => (int) $product->getId(), $products);

        return $this->guestPrice->getMany($ids, (int) $store->getWebsiteId());
    }

    /**
     * @param Product $product
     * @param Store $store
     * @return float|null the guest index price in base currency, null without an index row
     */
    public function guestPrice(Product $product, Store $store): ?float
    {
        return $this->guestPrice->get((int) $product->getId(), (int) $store->getWebsiteId());
    }

    /**
     * A guest index price as the product page shows it: display tax and display currency. A grouped or
     * dynamic price bundle is taxed as its items, or by its own tax class when they give no single
     * amount. Output that must not print a wrong price uses offerPrice().
     *
     * @param Product $product
     * @param float $guestPrice from guestPrice() or guestPrices()
     * @param Store $store
     * @return array{amount: string, currency: string} amount with two decimals and a dot
     */
    public function shownPrice(Product $product, float $guestPrice, Store $store): array
    {
        return $this->offerPrice($product, $guestPrice, $store)
            ?? $this->money($this->displayPrice->amount($product, $guestPrice, $store), $store);
    }

    /**
     * The price of the product's own Offer, as shownPrice() returns it. The page taxes a grouped or
     * dynamic price bundle price by the items behind it, never by the parent's own tax class.
     *
     * @param Product $product
     * @param float $guestPrice from guestPrice() or guestPrices()
     * @param Store $store
     * @return array{amount: string, currency: string}|null null when the items would show different amounts
     */
    public function offerPrice(Product $product, float $guestPrice, Store $store): ?array
    {
        $amounts = array_unique(array_map(
            fn (Product $taxed): float => $this->displayPrice->amount($taxed, $guestPrice, $store),
            $this->taxedAs($product, $store)
        ));

        return count($amounts) === 1 ? $this->money(reset($amounts), $store) : null;
    }

    /**
     * @param float $amount
     * @param Store $store
     * @return array{amount: string, currency: string}
     */
    private function money(float $amount, Store $store): array
    {
        return [
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => $this->displayPrice->currency($store),
        ];
    }

    /**
     * @param Product $product
     * @param Store $store
     * @return list<Product> the products whose tax class applies to the product's price
     */
    private function taxedAs(Product $product, Store $store): array
    {
        $type = $product->getTypeInstance();
        if ($type instanceof Bundle && (int) $product->getData('price_type') === BundlePrice::PRICE_TYPE_DYNAMIC) {
            // Optional items count too, so an add-on at another rate also leaves no single amount.
            /** @var array<int, Product> $items */
            $items = $type->getSelectionsCollection($type->getOptionsIds($product), $product)->getItems();

            return $this->buyable(array_values($items));
        }
        if ($type instanceof Grouped) {
            return $this->cheapest(array_values($type->getAssociatedProducts($product)), $store);
        }

        return [$product];
    }

    /**
     * The bundle selections behind the page's price: the enabled ones a shopper can buy. A sold out
     * bundle still shows a price, so then every enabled one counts.
     *
     * @param list<Product> $selections
     * @return list<Product>
     */
    private function buyable(array $selections): array
    {
        $enabled = array_filter(
            $selections,
            static fn (Product $product): bool => (int) $product->getStatus() === Status::STATUS_ENABLED
        );
        $salable = array_filter($enabled, static fn (Product $product): bool => (bool) $product->isSalable());

        return array_values($salable ?: $enabled);
    }

    /**
     * @param list<Product> $products
     * @param Store $store
     * @return list<Product> those with the lowest guest index price
     */
    private function cheapest(array $products, Store $store): array
    {
        $prices = $this->guestPrices($products, $store);
        if ($prices === []) {
            return [];
        }
        $lowest = min($prices);

        return array_values(array_filter(
            $products,
            static fn (Product $product): bool => ($prices[(int) $product->getId()] ?? null) === $lowest
        ));
    }

    /**
     * @param Product $product
     * @return bool whether the product can be bought now
     */
    public function isInStock(Product $product): bool
    {
        return (bool) $product->isSalable();
    }

    /**
     * The attribute's store value as plain text: option labels for select attributes, tags stripped.
     *
     * Magento_Review clears `short_description` on the shared product while it renders the product page
     * (Review\Block\Product\View::_toHtml), before the JSON-LD block. A cleared value falls back to the
     * value as loaded.
     *
     * @param Product $product
     * @param string|null $code attribute code, null for an unmapped property
     * @return string
     */
    public function attributeText(Product $product, ?string $code): string
    {
        if ($code === null) {
            return '';
        }
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute) {
            return '';
        }

        $value = in_array($attribute->getFrontendInput(), ['select', 'multiselect', 'boolean'], true)
            ? $product->getAttributeText($code)
            : ($product->getData($code) ?? $product->getOrigData($code));
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) || $value instanceof \Stringable ? self::text((string) $value) : '';
    }

    /**
     * @param string $value HTML or text
     * @return string plain text, entities decoded, whitespace collapsed
     */
    public static function text(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
