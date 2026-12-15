<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Sitemap;

use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Sitemap\Model\ResourceModel\Catalog\Product;
use Magento\Sitemap\Model\ResourceModel\Cms\Page;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Plugin\Sitemap\RecordEntities;
use PHPUnit\Framework\TestCase;

class RecordEntitiesTest extends TestCase
{
    /**
     * @param list<int> $noindexIds Product ids that are NOINDEX.
     */
    private function plugin(EntityIndex $index, bool $enabled = true, array $noindexIds = []): RecordEntities
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $indexability = $this->createStub(IndexabilityResolverInterface::class);
        $indexability->method('isIndexable')->willReturnCallback(
            static fn (string $type, int $id) => !($type === Provider::ENTITY_PRODUCT && in_array($id, $noindexIds, true))
        );

        return new RecordEntities($config, $index, $indexability);
    }

    /**
     * @return DataObject[]
     */
    private function items(): array
    {
        return [5 => new DataObject(['id' => 5, 'url' => 'a.html']), 6 => new DataObject(['id' => 6, 'url' => 'b'])];
    }

    public function testRecordsEachResourceWithItsEntityType(): void
    {
        $index = new EntityIndex();
        $plugin = $this->plugin($index);

        $items = $this->items();
        $this->assertSame($items, $plugin->afterGetCollection($this->createStub(Product::class), $items, '1'));
        $plugin->afterGetCollection($this->createStub(Category::class), [new DataObject(['id' => 7, 'url' => 'c.html'])], 1);
        $plugin->afterGetCollection($this->createStub(Page::class), [new DataObject(['id' => 8, 'url' => 'over-ons'])], 1);

        $this->assertSame([Provider::ENTITY_PRODUCT, 5], $index->find(1, 'a.html'));
        $this->assertSame([Provider::ENTITY_PRODUCT, 6], $index->find(1, 'b'));
        $this->assertSame([Provider::ENTITY_CATEGORY, 7], $index->find(1, 'c.html'));
        $this->assertSame([Provider::ENTITY_CMS_PAGE, 8], $index->find(1, 'over-ons'));
    }

    public function testRecordsNothingWhenDisabledOrNoCollection(): void
    {
        $index = new EntityIndex();

        $this->plugin($index, false)->afterGetCollection($this->createStub(Product::class), $this->items(), 1);
        $this->assertFalse($this->plugin($index)->afterGetCollection($this->createStub(Product::class), false, 1));

        $this->assertNull($index->find(1, 'a.html'));
    }

    public function testDropsNoindexEntitiesFromTheCollectionAndTheIndex(): void
    {
        $index = new EntityIndex();

        $result = $this->plugin($index, true, [5])->afterGetCollection($this->createStub(Product::class), $this->items(), 1);

        $this->assertSame([6], array_keys($result));
        $this->assertNull($index->find(1, 'a.html'));
        $this->assertSame([Provider::ENTITY_PRODUCT, 6], $index->find(1, 'b'));
    }

    public function testKeepsEverythingWhenDisabled(): void
    {
        $items = $this->items();

        $this->assertSame(
            $items,
            $this->plugin(new EntityIndex(), false, [5])->afterGetCollection($this->createStub(Product::class), $items, 1)
        );
    }
}
