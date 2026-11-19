<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\RichSnippets\Model\SocialMeta\Tags;

/**
 * Reads and writes the settings form at exactly one scope: default (store 0) or one store view.
 * An empty value deletes its row, so the scope falls back to the level above.
 *
 * Form keys are `<group>_<field>` and map to `nebula_richsnippets/<group>/<field>`.
 */
class ScopedSettings
{
    public const FLAGS = [
        'general_enabled',
        'website_enabled',
        'website_search_action',
        'organization_enabled',
        'organization_socials',
        'breadcrumbs_enabled',
        'faq_enabled',
        'category_enabled',
        'social_enabled',
        'product_enabled',
        'product_show_availability',
        'reviews_enabled',
        'product_variants',
    ];
    public const ATTRIBUTES = [
        'product_description_attribute',
        'product_brand_attribute',
        'product_gtin_attribute',
        'product_certification_attribute',
        'product_width_attribute',
        'product_height_attribute',
        'product_depth_attribute',
        'product_weight_attribute',
        'product_mpn_attribute',
        'product_model_attribute',
        'product_color_attribute',
        'product_material_attribute',
    ];
    public const CHOICES = [
        'organization_type' => Config::ORGANIZATION_TYPES,
        'product_offer_mode' => Config::OFFER_MODES,
        'product_condition' => Config::CONDITIONS,
        'relations_related' => Config::RELATION_PROPERTIES,
        'relations_upsell' => Config::RELATION_PROPERTIES,
        'relations_crosssell' => Config::RELATION_PROPERTIES,
        'product_width_unit' => Config::LENGTH_UNITS,
        'product_height_unit' => Config::LENGTH_UNITS,
        'product_depth_unit' => Config::LENGTH_UNITS,
        'product_weight_unit' => Config::WEIGHT_UNITS,
    ];
    /** Free text: tags stripped, whitespace collapsed, cut at the given length. */
    public const TEXTS = [
        'organization_name' => 120,
        'organization_description' => 300,
        'product_certification_issuers' => 200,
    ];
    /** X/Twitter handles, stored as `@name`; see Tags::handle(). */
    public const HANDLES = ['social_twitter_site', 'social_twitter_creator'];
    /** Contact point rows, posted as one JSON string; see ContactPoints. */
    public const CONTACT_POINTS = 'organization_contact_points';
    /** Attribute to schema.org property pairs; see VariesBy. */
    public const VARIES_BY = 'product_varies_by';
    /** Shipping detail rows, posted as one JSON string; see ShippingDetails. */
    public const SHIPPING_DETAILS = 'product_shipping_details';
    /** `code` or `code:UNIT` per line; see AdditionalProperties. */
    public const ADDITIONAL_PROPERTIES = 'product_additional_properties';
    /** Return policy rows, posted as one JSON string; see ReturnPolicies. */
    public const RETURN_POLICIES = 'organization_return_policies';
    public const DAYS = 'product_price_valid_days';
    public const MAX_DAYS = 3650;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly WriterInterface $writer,
        private readonly TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * Every key the settings form edits.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return [
            ...self::FLAGS,
            ...self::ATTRIBUTES,
            ...array_keys(self::CHOICES),
            ...array_keys(self::TEXTS),
            ...self::HANDLES,
            self::CONTACT_POINTS,
            self::VARIES_BY,
            self::SHIPPING_DETAILS,
            self::ADDITIONAL_PROPERTIES,
            self::RETURN_POLICIES,
            self::DAYS,
        ];
    }

    /**
     * `product_offer_mode` => `nebula_richsnippets/product/offer_mode`.
     */
    public static function path(string $key): string
    {
        [$group, $field] = explode('_', $key, 2);

        return Config::SECTION . '/' . $group . '/' . $field;
    }

    /**
     * The values stored at exactly this scope, without inherited values.
     *
     * @param int $storeId 0 for the default scope
     * @return array<string, string>
     */
    public function read(int $storeId): array
    {
        [$scope, $scopeId] = $this->scope($storeId);
        $collection = $this->collectionFactory->create()->addScopeFilter($scope, $scopeId, Config::SECTION);
        $byPath = [];
        foreach (self::keys() as $key) {
            $byPath[self::path($key)] = $key;
        }
        $values = [];
        foreach ($collection as $row) {
            $key = $byPath[(string) $row->getData('path')] ?? null;
            if ($key !== null) {
                $values[$key] = (string) $row->getData('value');
            }
        }

        return $values;
    }

    /**
     * Saves the posted values at this scope. Keys missing from the post are left alone.
     *
     * @param int $storeId 0 for the default scope
     * @param array<string, mixed> $post
     */
    public function save(int $storeId, array $post): void
    {
        [$scope, $scopeId] = $this->scope($storeId);
        foreach (self::keys() as $key) {
            if (!array_key_exists($key, $post)) {
                continue;
            }
            $value = self::clean($key, $post[$key]);
            if ($value === '') {
                $this->writer->delete(self::path($key), $scope, $scopeId);
            } else {
                $this->writer->save(self::path($key), $value, $scope, $scopeId);
            }
        }

        $this->cacheTypeList->cleanType('config');
        $this->cacheTypeList->invalidate('full_page');
    }

    /**
     * Cleans a posted value to what its key allows; anything else becomes empty, which inherits.
     */
    public static function clean(string $key, mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string) $value);
        if (in_array($key, self::FLAGS, true)) {
            return $value === '1' || $value === '0' ? $value : '';
        }
        if (in_array($key, self::ATTRIBUTES, true)) {
            return preg_match('/^[a-z][a-z0-9_]{0,59}$/', $value) === 1 ? $value : '';
        }
        if (isset(self::CHOICES[$key])) {
            return in_array($value, self::CHOICES[$key], true) ? $value : '';
        }
        if (isset(self::TEXTS[$key])) {
            $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

            return rtrim(mb_substr($text, 0, self::TEXTS[$key]));
        }
        if (in_array($key, self::HANDLES, true)) {
            return Tags::handle($value);
        }
        if ($key === self::CONTACT_POINTS) {
            return ContactPoints::clean($value);
        }
        if ($key === self::VARIES_BY) {
            return VariesBy::clean($value);
        }
        if ($key === self::SHIPPING_DETAILS) {
            return ShippingDetails::clean($value);
        }
        if ($key === self::ADDITIONAL_PROPERTIES) {
            return AdditionalProperties::clean($value);
        }
        if ($key === self::RETURN_POLICIES) {
            return ReturnPolicies::clean($value);
        }
        if ($key === self::DAYS) {
            return ctype_digit($value) && (int) $value >= 1 && (int) $value <= self::MAX_DAYS
                ? (string) (int) $value
                : '';
        }

        return '';
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function scope(int $storeId): array
    {
        return $storeId > 0
            ? [ScopeInterface::SCOPE_STORES, $storeId]
            : [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0];
    }
}
