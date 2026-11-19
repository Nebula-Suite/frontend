<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Schema\ProductMeasures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductMeasuresTest extends TestCase
{
    /**
     * The De Gouw mapping from the README: sheet sizes in cm, thickness in mm, weight not mapped.
     */
    private const DE_GOUW = [
        'nebula_richsnippets/product/width_attribute' => 'cal_breedte',
        'nebula_richsnippets/product/width_unit' => 'CMT',
        'nebula_richsnippets/product/height_attribute' => 'cal_lengte',
        'nebula_richsnippets/product/height_unit' => 'CMT',
        'nebula_richsnippets/product/depth_attribute' => 'cal_dikte',
        'nebula_richsnippets/product/depth_unit' => 'MMT',
        'nebula_richsnippets/product/additional_properties' => "dikte_decimal:MMT\nkwaliteit",
        'general/locale/weight_unit' => 'kgs',
    ];

    /**
     * code => [frontend input, value, store label]
     *
     * @var array<string, array{0: string, 1: mixed, 2: string}>
     */
    private const SHEET = [
        'cal_breedte' => ['text', '122', 'Breedte'],
        'cal_lengte' => ['text', '244', 'Lengte'],
        'cal_dikte' => ['text', '18', 'Dikte'],
        'dikte_decimal' => ['text', '18,5', 'Dikte'],
        'kwaliteit' => ['select', 'B/BB <i>WBP</i>', 'Kwaliteit'],
        'weight' => ['weight', '38.5000', 'Weight'],
    ];

    public function testDeGouwSheet(): void
    {
        self::assertSame([
            'width' => ['@type' => 'QuantitativeValue', 'value' => 122, 'unitCode' => 'CMT'],
            'height' => ['@type' => 'QuantitativeValue', 'value' => 244, 'unitCode' => 'CMT'],
            'depth' => ['@type' => 'QuantitativeValue', 'value' => 18, 'unitCode' => 'MMT'],
            'additionalProperty' => [
                ['@type' => 'PropertyValue', 'name' => 'Dikte', 'value' => 18.5, 'unitCode' => 'MMT'],
                ['@type' => 'PropertyValue', 'name' => 'Kwaliteit', 'value' => 'B/BB WBP'],
            ],
        ], $this->measures(self::DE_GOUW)->build($this->product(self::SHEET)));
    }

    public function testWeightInMagentosWeightUnit(): void
    {
        $node = $this->measures([
            'nebula_richsnippets/product/weight_attribute' => 'weight',
            'general/locale/weight_unit' => 'kgs',
        ])->build($this->product(self::SHEET));

        self::assertSame(['weight' => ['@type' => 'QuantitativeValue', 'value' => 38.5, 'unitCode' => 'KGM']], $node);
    }

    public function testMissingZeroAndUnknownValuesPrintNothing(): void
    {
        $node = $this->measures(self::DE_GOUW + [
            'nebula_richsnippets/product/weight_attribute' => 'weight',
        ])->build($this->product([
            'cal_breedte' => ['text', '0', 'Breedte'],
            'cal_lengte' => ['text', '', 'Lengte'],
            'cal_dikte' => ['text', 'n.v.t.', 'Dikte'],
            'dikte_decimal' => ['text', null, 'Dikte'],
            'kwaliteit' => ['select', false, 'Kwaliteit'],
            'weight' => ['weight', '0.0000', 'Weight'],
        ]));

        self::assertSame([], $node);
    }

    public function testNothingMappedPrintsNothing(): void
    {
        self::assertSame([], $this->measures([])->build($this->product(self::SHEET)));
    }

    public function testWeightFollowsMagentoUnitAndLengthDefaultsToCentimetres(): void
    {
        $config = new Config($this->scopeConfig([
            'nebula_richsnippets/product/width_unit' => 'KGM',
            'general/locale/weight_unit' => 'lbs',
        ]));

        self::assertSame('LBR', $config->getDimensionUnit('weight'));
        self::assertSame('CMT', $config->getDimensionUnit('width'));
        self::assertNull($config->getDimensionAttribute('length'));
    }

    #[DataProvider('numberCases')]
    public function testNumber(string $value, int|float|null $expected): void
    {
        self::assertSame($expected, ProductMeasures::number($value));
    }

    /**
     * @return array<string, array{0: string, 1: int|float|null}>
     */
    public static function numberCases(): array
    {
        return [
            'whole' => ['18', 18],
            'decimal comma' => ['18,5', 18.5],
            'magento decimal' => ['38.5000', 38.5],
            'option label with unit' => ['122cm', 122],
            'zero' => ['0', null],
            'negative' => ['-3', null],
            'text' => ['n.v.t.', null],
            'empty' => ['', null],
        ];
    }

    /**
     * @param array<string, string> $values
     */
    private function measures(array $values): ProductMeasures
    {
        return new ProductMeasures(new Config($this->scopeConfig($values)));
    }

    /**
     * @param array<string, string> $values
     */
    private function scopeConfig(array $values): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $values[$path] ?? null
        );

        return $scopeConfig;
    }

    /**
     * @param array<string, array{0: string, 1: mixed, 2: string}> $attributes
     */
    private function product(array $attributes): Product
    {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturnCallback(function (string $code) use ($attributes) {
            if (!isset($attributes[$code])) {
                return false;
            }
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getFrontendInput')->willReturn($attributes[$code][0]);
            $attribute->method('getStoreLabel')->willReturn($attributes[$code][2]);

            return $attribute;
        });

        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);
        $product->method('getStoreId')->willReturn(1);
        $product->method('getData')->willReturnCallback(
            static fn (string $code) => $attributes[$code][1] ?? null
        );
        $product->method('getAttributeText')->willReturnCallback(
            static fn (string $code) => $attributes[$code][1] ?? false
        );

        return $product;
    }
}
