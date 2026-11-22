<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Catalog\Model\Product;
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
     * A guest index price as the product page shows it: display tax and display currency.
     *
     * @param Product $product
     * @param float $guestPrice from guestPrice() or guestPrices()
     * @param Store $store
     * @return array{amount: string, currency: string} amount with two decimals and a dot
     */
    public function shownPrice(Product $product, float $guestPrice, Store $store): array
    {
        return [
            'amount' => number_format($this->displayPrice->amount($product, $guestPrice, $store), 2, '.', ''),
            'currency' => $this->displayPrice->currency($store),
        ];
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
