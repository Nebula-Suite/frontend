<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\ScopedSettings;

class ScopedSettingsTest extends TestCase
{
    public function testKeysMapToGroupAndField(): void
    {
        self::assertSame('nebula_richsnippets/general/enabled', ScopedSettings::path('general_enabled'));
        self::assertSame('nebula_richsnippets/product/offer_mode', ScopedSettings::path('product_offer_mode'));
        self::assertSame(
            'nebula_richsnippets/website/search_action',
            ScopedSettings::path('website_search_action')
        );
    }

    public function testTextSettingsAreFormKeys(): void
    {
        self::assertContains('organization_name', ScopedSettings::keys());
        self::assertContains('organization_description', ScopedSettings::keys());
        self::assertContains('organization_contact_points', ScopedSettings::keys());
        self::assertContains('product_shipping_details', ScopedSettings::keys());
        self::assertSame('nebula_richsnippets/product/shipping_details', ScopedSettings::path('product_shipping_details'));
        self::assertContains('organization_return_policies', ScopedSettings::keys());
        self::assertContains('social_twitter_creator', ScopedSettings::keys());
        self::assertSame('nebula_richsnippets/social/twitter_site', ScopedSettings::path('social_twitter_site'));
        self::assertSame('nebula_richsnippets/organization/name', ScopedSettings::path('organization_name'));
    }

    #[DataProvider('cleanCases')]
    public function testCleanKeepsOnlyAllowedValues(string $key, mixed $value, string $expected): void
    {
        self::assertSame($expected, ScopedSettings::clean($key, $value));
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: string}>
     */
    public static function cleanCases(): array
    {
        return [
            'flag yes' => ['general_enabled', '1', '1'],
            'flag junk inherits' => ['general_enabled', 'yes', ''],
            'reviews flag off' => ['reviews_enabled', '0', '0'],
            'type' => ['organization_type', 'WholesaleStore', 'WholesaleStore'],
            'unknown type' => ['organization_type', 'Shop', ''],
            'offer mode' => ['product_offer_mode', 'never', 'never'],
            'relation' => ['relations_crosssell', 'isAccessoryOrSparePartFor', 'isAccessoryOrSparePartFor'],
            'relation none' => ['relations_related', 'none', 'none'],
            'unknown relation' => ['relations_upsell', 'isSimilarTo', ''],
            'attribute' => ['product_gtin_attribute', 'ean_code', 'ean_code'],
            'mpn attribute' => ['product_mpn_attribute', 'part_number', 'part_number'],
            'colour attribute' => ['product_color_attribute', 'color', 'color'],
            'material attribute injection' => ['product_material_attribute', 'x y', ''],
            'attribute none' => ['product_brand_attribute', 'none', 'none'],
            'attribute injection' => ['product_brand_attribute', "x'; drop", ''],
            'days' => ['product_price_valid_days', ' 30 ', '30'],
            'shipping details' => ['product_shipping_details', '[{"country":"be","rate":"75"}]',
                '[{"country":"BE","rate":"75.00","handling_min":-1,"handling_max":-1,"transit_min":-1,"transit_max":-1}]'],
            'shipping details empty inherits' => ['product_shipping_details', '[]', ''],
            'days zero' => ['product_price_valid_days', '0', ''],
            'variants flag' => ['product_variants', '0', '0'],
            'varies by' => ['product_varies_by', 'Dikte = Size, color=color', 'dikte=size,color=color'],
            'varies by unknown property inherits' => ['product_varies_by', 'dikte=thickness', ''],
            'days too many' => ['product_price_valid_days', '4000', ''],
            'name' => ['organization_name', '  Garnica ', 'Garnica'],
            'name tags stripped' => ['organization_name', '<b>Garnica</b><script>x</script>', 'Garnicax'],
            'name whitespace collapsed' => ['organization_name', "Garnica\n  multiplex", 'Garnica multiplex'],
            'name empty inherits' => ['organization_name', '   ', ''],
            'name cut at 120' => ['organization_name', str_repeat('a', 130), str_repeat('a', 120)],
            'x site with @' => ['social_twitter_site', ' @myshop ', '@myshop'],
            'x site bare name' => ['social_twitter_site', 'myshop', '@myshop'],
            'x site profile url' => ['social_twitter_site', 'https://x.com/myshop', '@myshop'],
            'x creator junk inherits' => ['social_twitter_creator', 'my shop!', ''],
            'x creator too long inherits' => ['social_twitter_creator', str_repeat('a', 16), ''],
            'certification attribute' => ['product_certification_attribute', 'certificaat', 'certificaat'],
            'certification attribute bad code' => ['product_certification_attribute', 'cert body', ''],
            'certification issuers' => ['product_certification_issuers', " FSC,\n PEFC ", 'FSC, PEFC'],
            'certification issuers cut at 200' => ['product_certification_issuers', str_repeat('a', 210), str_repeat('a', 200)],
            'description cut at 300' => ['organization_description', str_repeat('é', 310), str_repeat('é', 300)],
            'description array' => ['organization_description', ['x'], ''],
            'contact points' => [
                'organization_contact_points',
                '[{"contact_type":"sales","email":"sales@example.com","telephone":""},{"contact_type":""}]',
                '[{"contact_type":"sales","telephone":"","email":"sales@example.com","area_served":[],"available_language":[]}]',
            ],
            'contact points none left inherits' => ['organization_contact_points', '[{"contact_type":""}]', ''],
            'dimension attribute' => ['product_depth_attribute', 'cal_dikte', 'cal_dikte'],
            'length unit' => ['product_depth_unit', 'MMT', 'MMT'],
            'weight unit on a length' => ['product_width_unit', 'KGM', ''],
            'weight unit' => ['product_weight_unit', 'KGM', 'KGM'],
            'additional properties' => ['product_additional_properties', " kwaliteit \n dikte_decimal:MMT", "kwaliteit\ndikte_decimal:MMT"],
            'return policies' => [
                'organization_return_policies',
                '[{"country":"nl","category":"MerchantReturnFiniteReturnWindow","days":"30","method":"ReturnByMail","fees":"FreeReturn"},{"country":""}]',
                '[{"country":"NL","category":"MerchantReturnFiniteReturnWindow","days":30,"method":"ReturnByMail","fees":"FreeReturn"}]',
            ],
            'return policies none left inherits' => ['organization_return_policies', '[{"country":"NL"}]', ''],
            'array' => ['general_enabled', ['1'], ''],
            'unknown key' => ['general_debug', '1', ''],
        ];
    }
}
