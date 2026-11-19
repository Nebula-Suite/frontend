<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Hreflang;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Hreflang\EntityUrlResolver;
use Nebula\Seo\SitemapRobots\Model\Hreflang\LandingPageUrlPath;
use PHPUnit\Framework\TestCase;

class EntityUrlResolverTest extends TestCase
{
    /**
     * @param array<string, int> $servedIdentifiers identifier => page id the router serves
     */
    private function resolver(
        ?string $rewritePath,
        string $pageIdentifier,
        array $servedIdentifiers,
        ?string $landingPath = null
    ): EntityUrlResolver {
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop/de/');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('home|2');

        $rewrite = null;
        if ($rewritePath !== null) {
            $rewrite = $this->createStub(UrlRewrite::class);
            $rewrite->method('getRequestPath')->willReturn($rewritePath);
        }
        $urlFinder = $this->createStub(UrlFinderInterface::class);
        $urlFinder->method('findOneByData')->willReturn($rewrite);

        $pages = $this->createStub(PageRepositoryInterface::class);
        $pages->method('getById')->willReturnCallback(function (int $id) use ($pageIdentifier) {
            if ($pageIdentifier === '') {
                throw new NoSuchEntityException();
            }
            $page = $this->createStub(PageInterface::class);
            $page->method('getIdentifier')->willReturn($pageIdentifier);

            return $page;
        });
        $pageResource = $this->createStub(PageResource::class);
        $pageResource->method('checkIdentifier')
            ->willReturnCallback(fn (string $identifier) => (string) ($servedIdentifiers[$identifier] ?? ''));

        $landing = $this->createStub(LandingPageUrlPath::class);
        $landing->method('resolve')->willReturn($landingPath);

        return new EntityUrlResolver($storeManager, $scopeConfig, $urlFinder, $pages, $pageResource, $landing);
    }

    public function testProductUsesItsRewritePath(): void
    {
        $url = $this->resolver('board.html', '', [])->resolve(Provider::ENTITY_PRODUCT, 7, 3);

        self::assertSame('https://shop/de/board.html', $url);
    }

    public function testProductWithoutRewriteHasNoUrl(): void
    {
        self::assertNull($this->resolver(null, '', [])->resolve(Provider::ENTITY_CATEGORY, 7, 3));
    }

    public function testHomePageMapsToTheBaseUrl(): void
    {
        $url = $this->resolver(null, 'home', ['home' => 2])->resolve(Provider::ENTITY_CMS_PAGE, 2, 3);

        self::assertSame('https://shop/de/', $url);
    }

    public function testCmsPageServedInTheStoreUsesItsIdentifier(): void
    {
        $url = $this->resolver(null, 'over-ons', ['over-ons' => 9])->resolve(Provider::ENTITY_CMS_PAGE, 9, 3);

        self::assertSame('https://shop/de/over-ons', $url);
    }

    public function testCmsPageShadowedByAnotherPageHasNoUrl(): void
    {
        // Another page with the same identifier is the one this store view serves.
        self::assertNull($this->resolver(null, 'home', ['home' => 21])->resolve(Provider::ENTITY_CMS_PAGE, 2, 5));
    }

    public function testMissingCmsPageHasNoUrl(): void
    {
        self::assertNull($this->resolver(null, '', [])->resolve(Provider::ENTITY_CMS_PAGE, 404, 3));
    }

    public function testLandingPageUsesItsStoreViewPath(): void
    {
        $url = $this->resolver('wrong.html', '', [], 'zomer-sale')->resolve(Provider::ENTITY_LANDING_PAGE, 4, 3);

        self::assertSame('https://shop/de/zomer-sale', $url);
    }

    public function testLandingPageNotLiveInTheStoreHasNoUrl(): void
    {
        self::assertNull($this->resolver('wrong.html', '', [], null)->resolve(Provider::ENTITY_LANDING_PAGE, 4, 3));
    }
}
