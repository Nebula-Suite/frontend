<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\RichSnippets\Model\SocialMeta\Tags;

/**
 * Reads the rich snippets settings for the current store view (store scope, falling back to the
 * default scope and then etc/config.xml).
 */
class Config
{
    public const SECTION = 'nebula_richsnippets';

    /** Commerce365 "Hide Prices for Guest Users"; a missing path counts as prices visible. */
    public const XML_PATH_C365_HIDE_PRICES_GUEST = 'commerce365config_general/b2b_pricing/hide_prices_guest';

    public const OFFER_MODE_AUTO = 'auto';
    public const OFFER_MODE_ALWAYS = 'always';
    public const OFFER_MODE_NEVER = 'never';
    public const OFFER_MODES = [self::OFFER_MODE_AUTO, self::OFFER_MODE_ALWAYS, self::OFFER_MODE_NEVER];

    public const ORGANIZATION_TYPES = ['Organization', 'LocalBusiness', 'HardwareStore', 'WholesaleStore', 'Store'];
    public const CONDITIONS = ['NewCondition', 'UsedCondition', 'RefurbishedCondition', 'DamagedCondition'];

    /** Magento's "Enable Reviews" (Catalog > Product Reviews); without it the page shows no reviews. */
    public const XML_PATH_REVIEWS_ACTIVE = 'catalog/review/active';

    /** Product relationship properties a link type can map to; `none` prints nothing for it. */
    public const RELATION_PROPERTIES = ['none', 'isRelatedTo', 'isAccessoryOrSparePartFor'];

    /** Attribute settings: this value switches the property off at a scope. */
    public const ATTRIBUTE_NONE = 'none';

    /** Magento's weight unit (`kgs` or `lbs`), the unit of the `weight` attribute. */
    public const XML_PATH_WEIGHT_UNIT = 'general/locale/weight_unit';

    /** The Product's QuantitativeValue properties, each with an attribute and a unit setting. */
    public const DIMENSIONS = ['width', 'height', 'depth', 'weight'];

    /** UN/CEFACT common codes: millimetre, centimetre, metre, inch, foot. */
    public const LENGTH_UNITS = ['MMT', 'CMT', 'MTR', 'INH', 'FOT'];
    /** UN/CEFACT common codes: gram, kilogram, pound, ounce. */
    public const WEIGHT_UNITS = ['GRM', 'KGM', 'LBR', 'ONZ'];
    /** Every unit an additional property may carry: lengths, weights, m², m³, litre, kg/m³, piece. */
    public const UNITS = [...self::LENGTH_UNITS, ...self::WEIGHT_UNITS, 'MTK', 'MTQ', 'LTR', 'KMQ', 'C62'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->flag('general/enabled');
    }

    public function isWebsiteEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('website/enabled');
    }

    public function isSearchActionEnabled(): bool
    {
        return $this->flag('website/search_action');
    }

    public function isOrganizationEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('organization/enabled');
    }

    public function getOrganizationType(): string
    {
        $type = $this->value('organization/type');

        return in_array($type, self::ORGANIZATION_TYPES, true) ? $type : 'WholesaleStore';
    }

    /**
     * The name for the WebSite and Organization nodes, when it should differ from the store information
     * name (which also names the store in e-mails). Empty means: use the store information name.
     */
    public function getOrganizationName(): string
    {
        return $this->value('organization/name');
    }

    /**
     * Optional `description` of the Organization node. Empty prints none.
     */
    public function getOrganizationDescription(): string
    {
        return $this->value('organization/description');
    }

    /**
     * The Organization's contact points, cleaned (see ContactPoints). Empty prints no contactPoint.
     *
     * @return list<array{contact_type: string, telephone: string, email: string, area_served: list<string>, available_language: list<string>}>
     */
    public function getContactPoints(): array
    {
        return ContactPoints::rows($this->value('organization/contact_points'));
    }

    /**
     * The Offer's shipping details, one row per country, cleaned (see ShippingDetails). Empty prints no
     * shippingDetails.
     *
     * @return list<array{country: string, rate: string, handling_min: int, handling_max: int, transit_min: int, transit_max: int}>
     */
    public function getShippingDetails(): array
    {
        return ShippingDetails::rows($this->value('product/shipping_details'));
    }

    /**
     * The shop's return policies, one per country, cleaned (see ReturnPolicies). Empty prints no
     * hasMerchantReturnPolicy.
     *
     * @return list<array{country: string, category: string, days: int, method: string, fees: string}>
     */
    public function getReturnPolicies(): array
    {
        return ReturnPolicies::rows($this->value('organization/return_policies'));
    }

    public function includeSocials(): bool
    {
        return $this->flag('organization/socials');
    }

    public function isBreadcrumbsEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('breadcrumbs/enabled');
    }

    public function isFaqEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('faq/enabled');
    }

    public function isCategoryEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('category/enabled');
    }

    /**
     * Open Graph and Twitter card tags on the home, CMS, category and product pages.
     */
    public function isSocialMetaEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('social/enabled');
    }

    /**
     * The twitter:site handle (`@name`); empty means the X link of the store's social links, if any.
     */
    public function getTwitterSite(): string
    {
        return Tags::handle($this->value('social/twitter_site'));
    }

    /**
     * The twitter:creator handle (`@name`); empty prints no twitter:creator.
     */
    public function getTwitterCreator(): string
    {
        return Tags::handle($this->value('social/twitter_creator'));
    }

    public function isProductEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('product/enabled');
    }

    public function getDescriptionAttribute(?int $storeId = null): ?string
    {
        return $this->attribute('product/description_attribute', $storeId);
    }

    public function getBrandAttribute(?int $storeId = null): ?string
    {
        return $this->attribute('product/brand_attribute', $storeId);
    }

    public function getGtinAttribute(?int $storeId = null): ?string
    {
        return $this->attribute('product/gtin_attribute', $storeId);
    }

    /**
     * The attribute whose values are printed as `hasCertification`; null prints none.
     */
    public function getCertificationAttribute(): ?string
    {
        return $this->attribute('product/certification_attribute');
    }

    /**
     * The issuers a certification's name is matched against for its `issuedBy`, in the configured
     * order: a comma separated list such as `FSC, PEFC`.
     *
     * @return list<string>
     */
    public function getCertificationIssuers(): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', $this->value('product/certification_issuers'))),
            static fn (string $issuer): bool => $issuer !== ''
        )));
    }

    /**
     * The attribute holding `width`, `height`, `depth` or `weight`; null prints none.
     */
    public function getDimensionAttribute(string $dimension): ?string
    {
        return in_array($dimension, self::DIMENSIONS, true)
            ? $this->attribute('product/' . $dimension . '_attribute')
            : null;
    }

    /**
     * The UN/CEFACT code of a dimension's values. Weight without its own unit follows Magento's
     * weight unit (KGM or LBR); a length without one is in centimetres.
     */
    public function getDimensionUnit(string $dimension): string
    {
        $unit = $this->value('product/' . $dimension . '_unit');
        if ($dimension === 'weight') {
            if (in_array($unit, self::WEIGHT_UNITS, true)) {
                return $unit;
            }
            $magentoUnit = (string) $this->scopeConfig->getValue(self::XML_PATH_WEIGHT_UNIT, ScopeInterface::SCOPE_STORE);

            return $magentoUnit === 'lbs' ? 'LBR' : 'KGM';
        }

        return in_array($unit, self::LENGTH_UNITS, true) ? $unit : 'CMT';
    }

    /**
     * The attributes printed as `additionalProperty`, cleaned (see AdditionalProperties).
     *
     * @return list<array{attribute: string, unit: string}>
     */
    public function getAdditionalProperties(): array
    {
        return AdditionalProperties::rows($this->value('product/additional_properties'));
    }

    public function getMpnAttribute(?int $storeId = null): ?string
    {
        return $this->attribute('product/mpn_attribute', $storeId);
    }

    public function getModelAttribute(): ?string
    {
        return $this->attribute('product/model_attribute');
    }

    public function getColorAttribute(): ?string
    {
        return $this->attribute('product/color_attribute');
    }

    public function getMaterialAttribute(): ?string
    {
        return $this->attribute('product/material_attribute');
    }

    public function getOfferMode(): string
    {
        $mode = $this->value('product/offer_mode');

        return in_array($mode, self::OFFER_MODES, true) ? $mode : self::OFFER_MODE_AUTO;
    }

    public function getPriceValidDays(): int
    {
        $days = (int) $this->value('product/price_valid_days');

        return $days > 0 ? min($days, 3650) : 365;
    }

    public function getCondition(): string
    {
        $condition = $this->value('product/condition');

        return in_array($condition, self::CONDITIONS, true) ? $condition : 'NewCondition';
    }

    public function showAvailability(): bool
    {
        return $this->flag('product/show_availability');
    }

    /**
     * Whether the Product node may carry `aggregateRating` and `review`: the setting is on and Magento's
     * reviews are enabled for this store view, so the page can show the reviews the markup describes.
     */
    public function isReviewsEnabled(): bool
    {
        return $this->isProductEnabled()
            && $this->flag('reviews/enabled')
            && $this->scopeConfig->isSetFlag(self::XML_PATH_REVIEWS_ACTIVE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The Product property a link type (related, upsell, crosssell) prints as, or null for none.
     */
    public function getRelationProperty(string $linkType): ?string
    {
        $property = $this->value('relations/' . $linkType);

        return in_array($property, self::RELATION_PROPERTIES, true) && $property !== 'none' ? $property : null;
    }

    /**
     * Configurables as a ProductGroup with hasVariant, grouped and bundle items as isRelatedTo.
     */
    public function showVariants(): bool
    {
        return $this->flag('product/variants');
    }

    /**
     * @return array<string, string> configurable attribute code => schema.org property, see VariesBy
     */
    public function getVariesBy(): array
    {
        return VariesBy::map($this->value('product/varies_by'));
    }

    /**
     * Whether guests see prices on this store view, per Commerce365. Without Commerce365 the path is
     * absent and prices count as visible.
     */
    public function guestPricesVisible(): bool
    {
        return !$this->scopeConfig->isSetFlag(self::XML_PATH_C365_HIDE_PRICES_GUEST, ScopeInterface::SCOPE_STORE);
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag(self::SECTION . '/' . $path, ScopeInterface::SCOPE_STORE);
    }

    private function value(string $path, ?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::SECTION . '/' . $path, ScopeInterface::SCOPE_STORE, $storeId));
    }

    private function attribute(string $path, ?int $storeId = null): ?string
    {
        $code = $this->value($path, $storeId);

        return $code === '' || $code === self::ATTRIBUTE_NONE ? null : $code;
    }
}
