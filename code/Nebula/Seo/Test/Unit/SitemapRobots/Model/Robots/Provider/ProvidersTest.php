<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots\Provider;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\EntityRobotsResolver;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\ActionProvider;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\EntityProvider;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\QueryParamProvider;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\StoreDefaultProvider;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;
use PHPUnit\Framework\TestCase;

class ProvidersTest extends TestCase
{
    private const SEARCH_FLAG = 'nebula_sitemap_robots/search/noindex';

    /**
     * @param array<int, bool> $flagByStore
     */
    private function search(array $flagByStore): ActionProvider
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $storeId): bool => $path === self::SEARCH_FLAG && ($flagByStore[$storeId] ?? false)
        );

        return new ActionProvider($scopeConfig, ['catalogsearch_result_index', 'catalogsearch_advanced_result'], 'NOINDEX,FOLLOW', self::SEARCH_FLAG);
    }

    public function testSearchIsNoindexPerStoreAndOptOutRestores(): void
    {
        $provider = $this->search([1 => true, 2 => false]);

        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, fullActionName: 'catalogsearch_result_index')));
        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, fullActionName: 'catalogsearch_advanced_result')));
        $this->assertNull($provider->provide(new RobotsContext(2, fullActionName: 'catalogsearch_result_index')));
        $this->assertNull($provider->provide(new RobotsContext(1, fullActionName: 'catalog_category_view')));
    }

    public function testActionWithoutFlagAlwaysApplies(): void
    {
        $provider = new ActionProvider($this->createStub(ScopeConfigInterface::class), ['cms_noroute_index'], 'NOINDEX');

        $this->assertSame('NOINDEX', $provider->provide(new RobotsContext(1, fullActionName: 'cms_noroute_index')));
        $this->assertNull($provider->provide(new RobotsContext(1, fullActionName: 'cms_page_view')));
    }

    public function testFilterQueryNeedsAValue(): void
    {
        $provider = new QueryParamProvider(['price', 'cat'], 'NOINDEX,FOLLOW');

        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, params: ['price' => '10-20'])));
        $this->assertSame('NOINDEX,FOLLOW', $provider->provide(new RobotsContext(1, params: ['cat' => ['3']])));
        $this->assertNull($provider->provide(new RobotsContext(1, params: ['price' => ''])));
        $this->assertNull($provider->provide(new RobotsContext(1, params: ['p' => '2'])));
    }

    public function testEntityProviderNeedsAnEntityAndTheMasterSwitch(): void
    {
        $resolver = $this->createStub(EntityRobotsResolver::class);
        $resolver->method('resolve')->willReturn('NOINDEX,NOFOLLOW');
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnCallback(static fn (?int $storeId): bool => $storeId === 1);
        $provider = new EntityProvider($resolver, $config);

        $this->assertSame('NOINDEX,NOFOLLOW', $provider->provide(new RobotsContext(1, 'product', 4)));
        $this->assertNull($provider->provide(new RobotsContext(2, 'product', 4)));
        $this->assertNull($provider->provide(new RobotsContext(1, fullActionName: 'catalogsearch_result_index')));
    }

    public function testStoreDefaultIsCoreDesignValue(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, int $storeId): string => $storeId === 1 ? 'INDEX,FOLLOW' : ''
        );
        $provider = new StoreDefaultProvider($scopeConfig);

        $this->assertSame('INDEX,FOLLOW', $provider->provide(new RobotsContext(1)));
        $this->assertNull($provider->provide(new RobotsContext(2)));
    }
}
