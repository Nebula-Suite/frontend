<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\LinkedProducts;
use Nebula\Seo\RichSnippets\Model\Schema\ProductLinks;
use PHPUnit\Framework\TestCase;

class ProductLinksTest extends TestCase
{
    public function testMapsEachLinkTypeToItsProperty(): void
    {
        $node = $this->build(
            ['related' => 'isRelatedTo', 'crosssell' => 'isAccessoryOrSparePartFor'],
            [
                'related' => [self::linked('Hinge', 'https://shop/hinge.html')],
                'upsell' => [self::linked('Unused', 'https://shop/unused.html')],
                'crosssell' => [self::linked('Cabinet', 'https://shop/cabinet.html')],
            ]
        );

        self::assertSame([
            'isRelatedTo' => [[
                '@type' => 'Product',
                '@id' => 'https://shop/hinge.html#product',
                'name' => 'Hinge',
                'url' => 'https://shop/hinge.html',
            ]],
            'isAccessoryOrSparePartFor' => [[
                '@type' => 'Product',
                '@id' => 'https://shop/cabinet.html#product',
                'name' => 'Cabinet',
                'url' => 'https://shop/cabinet.html',
            ]],
        ], $node);
    }

    public function testNothingMappedPrintsNothingAndLoadsNothing(): void
    {
        $linked = $this->createMock(LinkedProducts::class);
        $linked->expects(self::never())->method('get');

        self::assertSame([], $this->links([], $linked)->build($this->createStub(Product::class)));
    }

    public function testTwoTypesOnOnePropertyShareOneListWithoutDuplicates(): void
    {
        $node = $this->build(
            ['related' => 'isRelatedTo', 'upsell' => 'isRelatedTo'],
            [
                'related' => [self::linked('A', 'https://shop/a.html'), self::linked('B', 'https://shop/b.html')],
                'upsell' => [self::linked('B', 'https://shop/b.html'), self::linked('C', 'https://shop/c.html')],
            ]
        );

        self::assertSame(['A', 'B', 'C'], array_column($node['isRelatedTo'], 'name'));
    }

    public function testSkipsLinksWithoutNameOrUrl(): void
    {
        $node = $this->build(
            ['related' => 'isRelatedTo'],
            ['related' => [self::linked('  ', 'https://shop/a.html'), self::linked('B', ''), self::linked(' C ', 'https://shop/c.html')]]
        );

        self::assertSame(['C'], array_column($node['isRelatedTo'], 'name'));
    }

    public function testCapsEachProperty(): void
    {
        $many = [];
        for ($i = 1; $i <= 12; $i++) {
            $many[] = self::linked('P' . $i, 'https://shop/p' . $i . '.html');
        }
        $node = $this->build(
            ['related' => 'isRelatedTo', 'upsell' => 'isRelatedTo'],
            ['related' => array_slice($many, 0, 8), 'upsell' => array_slice($many, 8)]
        );

        self::assertCount(ProductLinks::MAX_PER_PROPERTY, $node['isRelatedTo']);
        self::assertSame('P10', $node['isRelatedTo'][9]['name']);
    }

    public function testMergeKeepsExistingEntriesFirstAndSkipsTheirUrls(): void
    {
        $linked = $this->createStub(LinkedProducts::class);
        $linked->method('get')->willReturn([
            self::linked('Item', 'https://shop/item.html'),
            self::linked('Hinge', 'https://shop/hinge.html'),
        ]);
        $own = ['@type' => 'Product', 'name' => 'Item', 'sku' => 'I1', 'url' => 'https://shop/item.html'];

        $node = $this->links(['related' => 'isRelatedTo'], $linked)
            ->merge(['@type' => 'Product', 'isRelatedTo' => [$own]], $this->createStub(Product::class));

        self::assertSame($own, $node['isRelatedTo'][0]);
        self::assertSame(['Item', 'Hinge'], array_column($node['isRelatedTo'], 'name'));
    }

    public function testMergeWithoutLinksLeavesTheNodeAlone(): void
    {
        $node = ['@type' => 'Product', 'name' => 'X'];

        self::assertSame($node, $this->links([], $this->createStub(LinkedProducts::class))
            ->merge($node, $this->createStub(Product::class)));
    }

    /**
     * @param array<string, string> $mapping link type => property
     * @param array<string, list<array{name: string, url: string}>> $links
     * @return array<string, mixed>
     */
    private function build(array $mapping, array $links): array
    {
        $linked = $this->createStub(LinkedProducts::class);
        $linked->method('get')->willReturnCallback(
            static fn (Product $product, string $type, int $limit): array => array_slice($links[$type] ?? [], 0, $limit)
        );

        return $this->links($mapping, $linked)->build($this->createStub(Product::class));
    }

    /**
     * @param array<string, string> $mapping
     */
    private function links(array $mapping, LinkedProducts $linked): ProductLinks
    {
        $config = $this->createStub(Config::class);
        $config->method('getRelationProperty')->willReturnCallback(
            static fn (string $type): ?string => $mapping[$type] ?? null
        );

        return new ProductLinks($config, $linked);
    }

    /**
     * @return array{name: string, url: string}
     */
    private static function linked(string $name, string $url): array
    {
        return ['name' => $name, 'url' => $url];
    }
}
