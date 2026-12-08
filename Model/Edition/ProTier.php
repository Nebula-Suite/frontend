<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model\Edition;

/**
 * The single list of what the NFT storefront sells as Pro: config paths, variants, category
 * attributes and individual option values. Anything not listed is Free.
 *
 * Moving a feature between tiers is an edit here. The list is the Free side of every Pro seam:
 * the admin reads it to show a Pro setting locked, so it names a path even after the live field
 * moves to a Pro package.
 */
class ProTier
{
    /** @var list<string> */
    public const CONFIG_PATHS = [
        'nebula_storefront/components/menu_departments_links',
        'nebula_storefront/components/pdp_jump_label_details',
        'nebula_storefront/components/pdp_jump_label_more',
        'nebula_storefront/components/pdp_jump_label_band',
        'nebula_storefront/components/pdp_jump_label_reviews',
        'nebula_storefront/components/pdp_jump_label_related',
        'nebula_storefront/catalog/brand_line_aside',
        'nebula_storefront/catalog/show_card_brand',
        'nebula_storefront/catalog/card_chip_attributes',
        'nebula_storefront/catalog/card_size_attribute',
        'nebula_storefront/catalog/eyebrow_source',
        'nebula_storefront/catalog/eyebrow_category_depth',
        'nebula_storefront/catalog/eyebrow_category_position',
        'nebula_storefront/catalog/eyebrow_badge_attribute',
        'nebula_storefront/catalog/key_fact_attributes',
        'nebula_storefront/catalog/key_fact_placement',
        'nebula_storefront/catalog/key_fact_tile_formats',
        'nebula_storefront/catalog/same_category_strip',
        'nebula_storefront/catalog/same_category_limit',
        'nebula_storefront/catalog/same_category_eyebrow',
        'nebula_storefront/catalog/same_category_link',
        'nebula_storefront/catalog/brand_spotlight',
        'nebula_storefront/catalog/brand_spotlight_brand_attribute',
        'nebula_storefront/catalog/brand_spotlight_range_attribute',
        'nebula_storefront/catalog/grid_promo',
        'nebula_storefront/catalog/grid_promo_block',
        'nebula_storefront/catalog/grid_promo_position',
        'nebula_storefront/catalog/grid_tile',
        'nebula_storefront/catalog/grid_tile_block',
        'nebula_storefront/catalog/grid_tile_row',
        'nebula_storefront/catalog/grid_tile_rotation',
        'nebula_storefront/catalog/profile_enabled',
        'nebula_storefront/catalog/profile_eyebrow',
        'nebula_storefront/catalog/profile_title_attribute',
        'nebula_storefront/catalog/profile_fact_attributes',
        'nebula_storefront/catalog/profile_chip_attribute',
        'nebula_storefront/catalog/profile_link',
        'nebula_storefront/catalog/pdp_band',
        'nebula_storefront/catalog/pdp_band_block',
        'nebula_storefront/catalog/specs_grouped',
        'nebula_storefront/product_highlights/enabled',
        'nebula_storefront/product_highlights/heading',
        'nebula_storefront/product_highlights/title_attribute',
        'nebula_storefront/product_highlights/fact_attributes',
        'nebula_storefront/product_highlights/list_attribute',
        'nebula_storefront/product_highlights/category_link',
        'nebula_checkout/marketing/enabled',
        'nebula_checkout/marketing/banner_cms_block',
        'nebula_checkout/marketing/aside_cms_block',
        'nebula_checkout/marketing/footer_cms_block',
        'nebula_checkout/marketing/usp_items',
        'nebula_checkout/marketing/free_shipping_threshold',
        'nebula_checkout/marketing/show_banner',
        'nebula_checkout/marketing/banner_text',
        'nebula_checkout/marketing/banner_type',
        'nebula_checkout/marketing/banner_from',
        'nebula_checkout/marketing/banner_to',
        'nebula_checkout/marketing/show_guarantee',
        'nebula_checkout/marketing/guarantee_title',
        'nebula_checkout/marketing/guarantee_text',
        'nebula_checkout/marketing/show_testimonial',
        'nebula_checkout/marketing/testimonial_quote',
        'nebula_checkout/marketing/testimonial_author',
        'nebula_checkout/marketing/testimonial_rating',
    ];

    /**
     * Config groups that are Pro as a whole on Free: the Pro fields are not rendered and the group
     * is locked. The listed field ids are Free fields that alone leave nothing to configure.
     *
     * @var array<string,list<string>> group path => Free field ids
     */
    public const LOCKED_GROUPS = [
        'nebula_checkout/marketing' => ['style'],
    ];

    /** @var array<string,list<string>> variant type => Pro keys */
    public const VARIANTS = [
        'header' => ['centered', 'clean', 'stacked'],
        'menu' => ['megamenu', 'departments', 'left', 'shop'],
        'footer' => ['mega'],
        'gallery' => ['grid', 'hero-grid', 'stack', 'stack-index', 'showcase'],
        'pdp-details' => ['jump', 'jump-tabs'],
    ];

    /** @var list<string> */
    public const CATEGORY_ATTRIBUTES = [
        'nebula_menu_label',
        'nebula_menu_text',
        'nebula_grid_promo_block',
        'nebula_grid_promo_position',
        'nebula_grid_tile_block',
        'nebula_grid_tile_row',
        'nebula_grid_tile_position',
        'nebula_gallery_variant',
        'nebula_pdp_band_block',
        'nebula_accent_color',
    ];

    /**
     * Option values that are Pro on a field that is itself Free.
     *
     * @var array<string,list<string>> config path => Pro values
     */
    public const OPTIONS = [
        'nebula_storefront/catalog/bundle_layout' => ['b', 'c'],
    ];

    /**
     * Whether a config path (section/group/field) is a Pro setting.
     *
     * @param string $path
     * @return bool
     */
    public function isConfigPath(string $path): bool
    {
        return in_array($path, self::CONFIG_PATHS, true);
    }

    /**
     * Whether a variant of a type is Pro.
     *
     * @param string $type registry type, such as `header` or `pdp-details`
     * @param string $key
     * @return bool
     */
    public function isVariant(string $type, string $key): bool
    {
        return in_array($key, self::VARIANTS[$type] ?? [], true);
    }

    /**
     * Whether a category attribute is a Pro setting.
     *
     * @param string $code
     * @return bool
     */
    public function isCategoryAttribute(string $code): bool
    {
        return in_array($code, self::CATEGORY_ATTRIBUTES, true);
    }

    /**
     * Whether one value of a Free field is a Pro option.
     *
     * @param string $path
     * @param string $value
     * @return bool
     */
    public function isOption(string $path, string $value): bool
    {
        return in_array($value, self::OPTIONS[$path] ?? [], true);
    }
}
