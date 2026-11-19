<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Observer;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Model\AbstractModel;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Resolver;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use Nebula\Seo\SitemapRobots\Model\Robots\HomePage;
use Nebula\Seo\SitemapRobots\Observer\RecordRobotsEntity;
use PHPUnit\Framework\TestCase;

class RecordRobotsEntityTest extends TestCase
{
    private function record(string $action, mixed $entity, int $homePageId = 0): ?array
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($action);
        $homePage = $this->createStub(HomePage::class);
        $homePage->method('pageId')->willReturn($homePageId);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $current = new CurrentEntity();

        (new RecordRobotsEntity(
            $current,
            $request,
            $homePage,
            $storeManager,
            Resolver::ENTITY_CMS_PAGE,
            'page',
            ['cms_page_view', 'cms_index_index']
        ))->execute(new Observer(['event' => new Event(['page' => $entity])]));

        return $current->get();
    }

    private function page(?int $id): AbstractModel
    {
        $page = $this->createStub(AbstractModel::class);
        $page->method('getId')->willReturn($id);

        return $page;
    }

    public function testRecordsThePageOnItsOwnUrl(): void
    {
        $this->assertSame([Resolver::ENTITY_CMS_PAGE, 7], $this->record('cms_page_view', $this->page(7), 3));
    }

    public function testHomeRouteRecordsTheConfiguredHomePageNotTheCampaignPage(): void
    {
        $this->assertSame([Resolver::ENTITY_CMS_PAGE, 3], $this->record('cms_index_index', $this->page(99), 3));
    }

    public function testHomeRouteWithoutConfiguredHomePageRecordsNothing(): void
    {
        $this->assertNull($this->record('cms_index_index', $this->page(99), 0));
    }

    public function testIgnoresOtherPagesAndMissingEntities(): void
    {
        $this->assertNull($this->record('checkout_cart_configure', $this->page(7)));
        $this->assertNull($this->record('cms_page_view', $this->page(null)));
        $this->assertNull($this->record('cms_page_view', new DataObject(['id' => 7])));
        $this->assertNull($this->record('cms_page_view', null));
    }
}
