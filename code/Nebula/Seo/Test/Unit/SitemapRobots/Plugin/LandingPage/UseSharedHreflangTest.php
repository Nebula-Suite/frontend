<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\LandingPage;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\Hreflang;
use Nebula\Seo\SitemapRobots\Model\Hreflang\LandingPageHeadAlternates;
use Nebula\Seo\SitemapRobots\Plugin\LandingPage\UseSharedHreflang;
use PHPUnit\Framework\TestCase;

class UseSharedHreflangTest extends TestCase
{
    private function plugin(LandingPageHeadAlternates $alternates): UseSharedHreflang
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new UseSharedHreflang($alternates, $storeManager);
    }

    private function page(?int $id): LandingPageInterface
    {
        $page = $this->createStub(LandingPageInterface::class);
        $page->method('getPageId')->willReturn($id);

        return $page;
    }

    public function testHeadPrintsTheSharedSetForTheRenderedStore(): void
    {
        $set = ['nl-nl' => 'https://shop/nl/zomer', 'en-us' => 'https://shop/summer', 'x-default' => 'https://shop/summer'];
        $alternates = $this->createMock(LandingPageHeadAlternates::class);
        $alternates->expects(self::once())->method('for')->with(4, 2)->willReturn($set);

        $result = $this->plugin($alternates)->aroundFor(
            $this->createStub(Hreflang::class),
            static fn () => self::fail('The landing page model must not run.'),
            $this->page(4)
        );

        self::assertSame($set, $result);
    }

    public function testUnsavedPageKeepsTheLandingPageModel(): void
    {
        $alternates = $this->createMock(LandingPageHeadAlternates::class);
        $alternates->expects(self::never())->method('for');

        $result = $this->plugin($alternates)->aroundFor(
            $this->createStub(Hreflang::class),
            static fn () => ['en-us' => 'own'],
            $this->page(null)
        );

        self::assertSame(['en-us' => 'own'], $result);
    }
}
