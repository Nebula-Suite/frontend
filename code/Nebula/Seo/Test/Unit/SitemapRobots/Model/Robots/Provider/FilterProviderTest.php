<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots\Provider;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Seo\SitemapRobots\Model\Config\Source\FilterableAttribute;
use Nebula\Seo\SitemapRobots\Model\Robots\FilterableAttributes;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\FilterProvider;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;
use PHPUnit\Framework\TestCase;

class FilterProviderTest extends TestCase
{
    private int $loads = 0;

    /**
     * @param array<string, string> $labels Attribute code to label, as the query returns them.
     */
    private function attributes(array $labels): FilterableAttributes
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturnCallback(function () use ($labels): array {
            $this->loads++;

            return $labels;
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new FilterableAttributes($resource);
    }

    /**
     * @param array<int, string> $keepByStore Store id to the stored Keep Indexable value.
     */
    private function provider(array $keepByStore = [], ?FilterableAttributes $attributes = null): FilterProvider
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, int $storeId): ?string
                => $path === FilterProvider::KEEP_INDEXABLE ? ($keepByStore[$storeId] ?? null) : null
        );

        return new FilterProvider(
            $attributes ?? $this->attributes(['price' => 'Price', 'brand' => 'Brand', 'color' => 'Colour']),
            $scopeConfig,
            ['cat' => 'cat'],
            'NOINDEX,FOLLOW'
        );
    }

    public function testWatchesEveryFilterableAttributeAndCat(): void
    {
        $this->assertSame(['cat', 'brand', 'color', 'price'], $this->provider()->watched(1));
    }

    public function testKeepIndexableRemovesAttributesPerStore(): void
    {
        $provider = $this->provider([1 => 'brand', 2 => ' brand , price ,']);

        $this->assertSame(['cat', 'color', 'price'], $provider->watched(1));
        $this->assertSame(['cat', 'color'], $provider->watched(2));
        $this->assertSame(['cat', 'brand', 'color', 'price'], $provider->watched(3));
    }

    public function testAnyFilterParameterIsNoindex(): void
    {
        $provider = $this->provider();

        foreach (['brand' => '12', 'color' => '49', 'price' => '10-20', 'cat' => ['3']] as $param => $value) {
            $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, params: [$param => $value])), $param);
        }
        $this->assertNull($provider->provide(new RobotsContext(1, params: ['brand' => ''])));
        $this->assertNull($provider->provide(new RobotsContext(1, params: ['p' => '2', 'product_list_order' => 'name'])));
        $this->assertNull($provider->provide(new RobotsContext(1)));
    }

    public function testKeptAttributeStaysIndexableUnlessAnotherFilterIsSet(): void
    {
        $provider = $this->provider([1 => 'brand']);

        $this->assertNull($provider->provide(new RobotsContext(1, params: ['brand' => '12'])));
        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, params: ['brand' => '12', 'color' => '49'])));
        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(2, params: ['brand' => '12'])));
    }

    public function testAttributesLoadOnceAndOnlyForPagesWithParameters(): void
    {
        $attributes = $this->attributes(['brand' => 'Brand']);
        $provider = $this->provider([], $attributes);

        $provider->provide(new RobotsContext(1));
        $this->assertSame(0, $this->loads);

        $provider->provide(new RobotsContext(1, params: ['brand' => '1']));
        $provider->provide(new RobotsContext(2, params: ['p' => '2']));
        $this->assertSame(1, $this->loads);
    }

    public function testSourceListsAttributesByLabel(): void
    {
        $source = new FilterableAttribute($this->attributes(['manufacturer' => 'brand', 'color' => '', 'activity' => 'Activity']));

        $this->assertSame([
            ['value' => 'activity', 'label' => 'Activity (activity)'],
            ['value' => 'manufacturer', 'label' => 'brand (manufacturer)'],
            ['value' => 'color', 'label' => 'color (color)'],
        ], $source->toOptionArray());
    }
}
