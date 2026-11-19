<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use Nebula\Seo\RichSnippets\Model\GuestPrice;
use Nebula\Seo\RichSnippets\Model\ProductReviews;
use Nebula\Seo\RichSnippets\Model\ProductRelations;

/**
 * Product for the product page, with an Offer only when the offer mode allows it.
 *
 * Prices come from Model\GuestPrice (the guest price index), never from the product's price info,
 * so the node is the same for every visitor and safe in the full page cache. In `auto` mode the
 * Offer follows Commerce365's "Hide Prices for Guest Users": Google wants the structured price to
 * match the visible one, and a hidden price has nothing to match. Availability is an Offer
 * property, so it is only printed with an Offer.
 *
 * A configurable prints as a ProductGroup: no Offer of its own, one Product per enabled variant with
 * a guest price Offer in `hasVariant`. The group carries the parent's own reviews, the ones the product
 * page lists; the variants' reviews are not rolled up. Google's product snippet rules want every
 * Product to have an Offer, a review or an aggregateRating, and the variants carry only the Offer,
 * so a variant without one is left out, and a configurable with no priced variant at all (guest
 * prices hidden, offer mode `never`, no guest price indexed) prints as a plain Product (#39).
 * Grouped and bundle products keep their Product and Offer and list their items in `isRelatedTo`.
 *
 * A plain Product with none of an Offer, a review or an aggregateRating is not printed at all: it
 * would fail the same rule (#41). That covers a simple, grouped or bundle product without a guest
 * Offer or reviews, and a configurable with no priced variant and no reviews of its own. The other
 * schema types on the page come from their own builders and are not affected.
 */
class ProductBuilder implements SchemaBuilderInterface
{
    private const DESCRIPTION_MAX_LENGTH = 5000;

    public function __construct(
        private readonly Config $config,
        private readonly CatalogHelper $catalogHelper,
        private readonly ProductImages $images,
        private readonly StoreManagerInterface $storeManager,
        private readonly GuestPrice $guestPrice,
        private readonly DisplayPrice $displayPrice,
        private readonly TimezoneInterface $timezone,
        private readonly ProductLinks $links,
        private readonly ProductRelations $relations,
        private readonly OfferShippingDetails $shippingDetails,
        private readonly ProductMeasures $measures,
        private readonly ProductCertifications $certifications,
        private readonly ProductReviews $reviews
    ) {
    }

    public function build(): ?array
    {
        if (!$this->config->isProductEnabled()) {
            return null;
        }
        $product = $this->catalogHelper->getProduct();
        if (!$product instanceof Product || !$product->getId()) {
            return null;
        }

        $url = (string) $product->getProductUrl();
        $node = [
            '@type' => 'Product',
            '@id' => $url . '#product',
            'name' => self::text((string) $product->getName()),
            'sku' => (string) $product->getSku(),
            'url' => $url,
        ];

        $description = $this->attributeText($product, $this->config->getDescriptionAttribute());
        if ($description !== '') {
            $node['description'] = mb_substr($description, 0, self::DESCRIPTION_MAX_LENGTH);
        }
        $image = $this->images->forProduct($product);
        if ($image !== null) {
            $node['image'] = $image;
        }
        $brand = $this->attributeText($product, $this->config->getBrandAttribute());
        if ($brand !== '') {
            $node['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }
        $gtin = $this->attributeText($product, $this->config->getGtinAttribute());
        if ($gtin !== '') {
            $node['gtin'] = $gtin;
        }
        if ($this->config->showVariants()) {
            $variants = $this->relations->variants($product);
            $group = $variants !== null && $variants['products'] !== []
                ? $this->productGroup($node, $product, $variants)
                : null;
            if ($group !== null) {
                return $group;
            }
        }
        $node += $this->measures->build($product);
        foreach ($this->textProperties() as $property => $code) {
            $value = $this->attributeText($product, $code);
            if ($value !== '') {
                $node[$property] = $value;
            }
        }
        $node += $this->certifications->build($product);
        $offer = $this->offer($product, $url, $this->guestPrice($product));
        if ($offer !== null) {
            $node['offers'] = $offer;
        }
        $node += $this->reviews->build($product);
        if (!self::hasSnippetProperty($node)) {
            return null;
        }
        $items = $this->config->showVariants() ? $this->relations->items($product) : [];
        if ($items !== []) {
            $node['isRelatedTo'] = $this->relatedItems($items, $url);
        }

        return $this->links->merge($node, $product);
    }

    /**
     * Product properties filled from a mapped attribute, as schema.org property => attribute code.
     *
     * @return array<string, string|null>
     */
    private function textProperties(): array
    {
        return [
            'mpn' => $this->config->getMpnAttribute(),
            'model' => $this->config->getModelAttribute(),
            'color' => $this->config->getColorAttribute(),
            'material' => $this->config->getMaterialAttribute(),
        ];
    }

    /**
     * Whether this store view prints an Offer at all, before looking for a price.
     */
    public function offerAllowed(): bool
    {
        return match ($this->config->getOfferMode()) {
            Config::OFFER_MODE_ALWAYS => true,
            Config::OFFER_MODE_NEVER => false,
            default => $this->config->guestPricesVisible(),
        };
    }

    /**
     * The configurable as a ProductGroup of its priced variants, or null when no variant has an Offer.
     * Google reads the Offers on the variants, so the group has none.
     *
     * @param array<string, mixed> $node
     * @param array{attributes: list<array{code: string, label: string}>, products: list<Product>} $variants
     * @return array<string, mixed>|null
     */
    private function productGroup(array $node, Product $product, array $variants): ?array
    {
        $prices = $this->guestPrices($variants['products']);
        $offers = [];
        foreach ($variants['products'] as $index => $variant) {
            $offer = $this->offer($variant, (string) $node['url'], $prices[(int) $variant->getId()] ?? null);
            if ($offer !== null) {
                $offers[$index] = $offer;
            }
        }
        if ($offers === []) {
            return null;
        }

        $url = (string) $node['url'];
        $node['@type'] = 'ProductGroup';
        $node['productGroupID'] = (string) $product->getSku();

        $mapped = $this->config->getVariesBy();
        $variesBy = [];
        foreach ($variants['attributes'] as $attribute) {
            if (isset($mapped[$attribute['code']])) {
                $variesBy[] = 'https://schema.org/' . $mapped[$attribute['code']];
            }
        }
        if ($variesBy !== []) {
            $node['variesBy'] = array_values(array_unique($variesBy));
        }

        $node['hasVariant'] = [];
        foreach ($offers as $index => $offer) {
            $variant = $variants['products'][$index];
            $sku = (string) $variant->getSku();
            $child = [
                '@type' => 'Product',
                '@id' => $url . '#variant-' . rawurlencode($sku),
                'name' => self::text((string) $variant->getName()),
                'sku' => $sku,
                'url' => $url,
            ];
            $image = $this->images->forProduct($variant);
            if ($image !== null || isset($node['image'])) {
                $child['image'] = $image ?? $node['image'];
            }
            $gtin = $this->attributeText($variant, $this->config->getGtinAttribute());
            if ($gtin !== '') {
                $child['gtin'] = $gtin;
            }
            foreach ($variants['attributes'] as $attribute) {
                $value = $this->attributeText($variant, $attribute['code']);
                if ($value === '') {
                    continue;
                }
                $property = $mapped[$attribute['code']] ?? null;
                if ($property !== null) {
                    $child[$property] = $value;
                } else {
                    $child['additionalProperty'][] = [
                        '@type' => 'PropertyValue',
                        'name' => $attribute['label'] !== '' ? $attribute['label'] : $attribute['code'],
                        'value' => $value,
                    ];
                }
            }
            $child['offers'] = $offer;
            $node['hasVariant'][] = $child;
        }
        $node += $this->reviews->build($product);

        return $node;
    }

    /**
     * Grouped items and bundle selections, each with its own guest price Offer when it has one. An item
     * that is not visible on its own links to the parent page.
     *
     * @param list<Product> $items
     * @return list<array<string, mixed>>
     */
    private function relatedItems(array $items, string $parentUrl): array
    {
        $prices = $this->guestPrices($items);
        $nodes = [];
        foreach ($items as $item) {
            $url = $item->isVisibleInSiteVisibility() ? (string) $item->getProductUrl() : $parentUrl;
            $node = [
                '@type' => 'Product',
                'name' => self::text((string) $item->getName()),
                'sku' => (string) $item->getSku(),
                'url' => $url,
            ];
            $image = $this->images->forProduct($item);
            if ($image !== null) {
                $node['image'] = $image;
            }
            $offer = $this->offer($item, $url, $prices[(int) $item->getId()] ?? null);
            if ($offer !== null) {
                $node['offers'] = $offer;
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * Guest prices for these products, keyed by id; empty when the store view prints no Offer.
     *
     * @param list<Product> $products
     * @return array<int, float>
     */
    private function guestPrices(array $products): array
    {
        if (!$this->offerAllowed()) {
            return [];
        }
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $ids = array_map(static fn (Product $product): int => (int) $product->getId(), $products);

        return $this->guestPrice->getMany($ids, (int) $store->getWebsiteId());
    }

    private function guestPrice(Product $product): ?float
    {
        if (!$this->offerAllowed()) {
            return null;
        }
        /** @var Store $store */
        $store = $this->storeManager->getStore();

        return $this->guestPrice->get((int) $product->getId(), (int) $store->getWebsiteId());
    }

    /**
     * @return array<string, string>|null
     */
    private function offer(Product $product, string $url, ?float $price): ?array
    {
        if (!$this->offerAllowed() || $price === null || $price <= 0) {
            return null;
        }

        $validUntil = $this->timezone->date()
            ->modify('+' . $this->config->getPriceValidDays() . ' days')
            ->format('Y-m-d');
        $offer = [
            '@type' => 'Offer',
            'url' => $url,
            'price' => number_format($this->displayPrice->amount($product, $price), 2, '.', ''),
            'priceCurrency' => $this->displayPrice->currency(),
            'priceValidUntil' => $validUntil,
            'itemCondition' => 'https://schema.org/' . $this->config->getCondition(),
        ];
        if ($this->config->showAvailability()) {
            $offer['availability'] = $product->isSalable()
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock';
        }
        $offer += $this->shippingDetails->build();
        $policies = $this->returnPolicies();
        if ($policies !== []) {
            $offer['hasMerchantReturnPolicy'] = count($policies) === 1 ? $policies[0] : $policies;
        }

        return $offer;
    }

    /**
     * One MerchantReturnPolicy per configured country. Days only for a finite window; method and fees
     * only when set (a country that permits no returns has neither).
     *
     * @return list<array<string, string|int>>
     */
    private function returnPolicies(): array
    {
        $policies = [];
        foreach ($this->config->getReturnPolicies() as $row) {
            $policy = [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => $row['country'],
                'returnPolicyCategory' => 'https://schema.org/' . $row['category'],
            ];
            if ($row['days'] > 0) {
                $policy['merchantReturnDays'] = $row['days'];
            }
            if ($row['method'] !== '') {
                $policy['returnMethod'] = 'https://schema.org/' . $row['method'];
            }
            if ($row['fees'] !== '') {
                $policy['returnFees'] = 'https://schema.org/' . $row['fees'];
            }
            $policies[] = $policy;
        }

        return $policies;
    }

    /**
     * The attribute's store value as plain text: option labels for select attributes, tags stripped.
     */
    private function attributeText(Product $product, ?string $code): string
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
            : $product->getData($code);
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) || $value instanceof \Stringable ? self::text((string) $value) : '';
    }

    /**
     * Whether the node has one of the properties Google's product snippet rules require: an Offer,
     * a review or an aggregateRating. Without one the Rich Results Test reports an invalid item (#41).
     *
     * @param array<string, mixed> $node
     */
    private static function hasSnippetProperty(array $node): bool
    {
        return isset($node['offers']) || isset($node['review']) || isset($node['aggregateRating']);
    }

    private static function text(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
