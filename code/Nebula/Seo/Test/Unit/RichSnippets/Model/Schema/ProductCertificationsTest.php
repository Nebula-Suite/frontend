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
use Nebula\Seo\RichSnippets\Model\Schema\ProductCertifications;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductCertificationsTest extends TestCase
{
    /**
     * The De Gouw mapping from the README.
     */
    private const DE_GOUW = [
        'nebula_richsnippets/product/certification_attribute' => 'certificaat',
        'nebula_richsnippets/product/certification_issuers' => 'FSC, PEFC',
    ];

    public function testDeGouwSheet(): void
    {
        self::assertSame([
            'hasCertification' => [[
                '@type' => 'Certification',
                'name' => 'FSC Mix 70%',
                'issuedBy' => ['@type' => 'Organization', 'name' => 'FSC'],
            ]],
        ], $this->certifications(self::DE_GOUW)->build($this->product(['certificaat' => ['select', 'FSC Mix 70%']])));
    }

    public function testMultiselectPrintsOnePerOptionWithoutRepeats(): void
    {
        $node = $this->certifications(self::DE_GOUW)->build($this->product([
            'certificaat' => ['multiselect', ['100% PEFC  Certified', '<b>EU Ecolabel</b>', '', 'EU Ecolabel']],
        ]));

        self::assertSame([
            'hasCertification' => [
                [
                    '@type' => 'Certification',
                    'name' => '100% PEFC Certified',
                    'issuedBy' => ['@type' => 'Organization', 'name' => 'PEFC'],
                ],
                ['@type' => 'Certification', 'name' => 'EU Ecolabel'],
            ],
        ], $node);
    }

    public function testCutAtTheMaximum(): void
    {
        $node = $this->certifications(self::DE_GOUW)->build($this->product([
            'certificaat' => ['multiselect', array_map(static fn (int $i): string => 'Label ' . $i, range(1, 15))],
        ]));

        self::assertCount(ProductCertifications::MAX_CERTIFICATIONS, $node['hasCertification']);
    }

    /**
     * @param array<string, array{0: string, 1: mixed}> $attributes
     */
    #[DataProvider('nothingCases')]
    public function testPrintsNothing(array $config, array $attributes): void
    {
        self::assertSame([], $this->certifications($config)->build($this->product($attributes)));
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: array<string, array{0: string, 1: mixed}>}>
     */
    public static function nothingCases(): array
    {
        return [
            'nothing mapped' => [[], ['certificaat' => ['select', 'FSC 100%']]],
            'switched off' => [
                ['nebula_richsnippets/product/certification_attribute' => 'none'],
                ['certificaat' => ['select', 'FSC 100%']],
            ],
            'no value' => [self::DE_GOUW, ['certificaat' => ['select', false]]],
            'unknown attribute' => [self::DE_GOUW, []],
            'yes/no attribute' => [self::DE_GOUW, ['certificaat' => ['boolean', 'No']]],
        ];
    }

    #[DataProvider('issuerCases')]
    public function testIssuer(string $label, ?string $expected): void
    {
        self::assertSame($expected, ProductCertifications::issuer($label, ['FSC', 'PEFC', 'EU Ecolabel']));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function issuerCases(): array
    {
        return [
            'leading word' => ['FSC Mix Credit', 'FSC'],
            'inside the name' => ['70% PEFC Certified', 'PEFC'],
            'ignores case' => ['fsc 100%', 'FSC'],
            'registered sign' => ['FSC® Mix', 'FSC'],
            'two words' => ['EU Ecolabel 2024', 'EU Ecolabel'],
            'part of a word' => ['FSCX', null],
            'none' => ['KOMO', null],
        ];
    }

    public function testIssuersAreTrimmedWithoutEmptiesOrRepeats(): void
    {
        $config = new Config($this->scopeConfig([
            'nebula_richsnippets/product/certification_issuers' => ' FSC ,, PEFC, FSC ',
        ]));

        self::assertSame(['FSC', 'PEFC'], $config->getCertificationIssuers());
        self::assertSame([], (new Config($this->scopeConfig([])))->getCertificationIssuers());
    }

    /**
     * @param array<string, string> $values
     */
    private function certifications(array $values): ProductCertifications
    {
        return new ProductCertifications(new Config($this->scopeConfig($values)));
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
     * @param array<string, array{0: string, 1: mixed}> $attributes code => [frontend input, value]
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

            return $attribute;
        });

        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);
        $product->method('getData')->willReturnCallback(
            static fn (string $code) => $attributes[$code][1] ?? null
        );
        $product->method('getAttributeText')->willReturnCallback(
            static fn (string $code) => $attributes[$code][1] ?? false
        );

        return $product;
    }
}
