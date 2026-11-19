<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Sitemap;

use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Plugin\Sitemap\RecordBatchProducts;
use PHPUnit\Framework\TestCase;

class RecordBatchProductsTest extends TestCase
{
    /**
     * @param list<int> $noindexIds
     */
    private function plugin(EntityIndex $index, bool $enabled = true, array $noindexIds = []): RecordBatchProducts
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $indexability = $this->createStub(IndexabilityResolverInterface::class);
        $indexability->method('isIndexable')->willReturnCallback(
            static fn (string $type, int $id) => !in_array($id, $noindexIds, true)
        );

        return new RecordBatchProducts($config, $index, $indexability);
    }

    /**
     * @return \Generator<DataObject>
     */
    private function stream(): \Generator
    {
        yield new DataObject(['id' => 5, 'url' => 'a.html']);
        yield new DataObject(['id' => 6, 'url' => 'b.html']);
        yield new DataObject(['id' => 7, 'url' => 'c.html']);
    }

    public function testIndexesEachProductOnlyWhileItsRowIsWritten(): void
    {
        $index = new EntityIndex();
        $result = $this->plugin($index)->afterGetCollection($this->createStub(Product::class), $this->stream(), '1');

        $seen = [];
        foreach ($result as $product) {
            $url = $product->getUrl();
            $seen[] = $url;
            $this->assertSame([Provider::ENTITY_PRODUCT, (int) $product->getId()], $index->find(1, $url));
            if ($url !== 'a.html') {
                $this->assertNull($index->find(1, 'a.html'));
            }
        }

        $this->assertSame(['a.html', 'b.html', 'c.html'], $seen);
        $this->assertNull($index->find(1, 'c.html'));
    }

    public function testDropsNoindexProducts(): void
    {
        $result = $this->plugin(new EntityIndex(), true, [6])
            ->afterGetCollection($this->createStub(Product::class), $this->stream(), 1);

        $urls = [];
        foreach ($result as $product) {
            $urls[] = $product->getUrl();
        }
        $this->assertSame(['a.html', 'c.html'], $urls);
    }

    public function testLeavesTheStreamAloneWhenDisabledOrMissing(): void
    {
        $stream = $this->stream();
        $plugin = $this->plugin(new EntityIndex(), false);

        $this->assertSame($stream, $plugin->afterGetCollection($this->createStub(Product::class), $stream, 1));
        $this->assertFalse($this->plugin(new EntityIndex())->afterGetCollection($this->createStub(Product::class), false, 1));
    }
}
