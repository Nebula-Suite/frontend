<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Page;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Resolver;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsPool;
use Nebula\Seo\SitemapRobots\Plugin\Page\ApplyDefaultRobots;
use PHPUnit\Framework\TestCase;

class ApplyDefaultRobotsTest extends TestCase
{
    /** @var list<RobotsContext> */
    private array $asked = [];

    /** @var list<string> */
    private array $set = [];

    /**
     * @param array{0: string, 1: int}|null $entity What the observer recorded.
     * @param string|null $existing The robots value already on the page.
     * @param array<string, mixed> $query
     */
    private function apply(?array $entity, ?string $existing = null, ?string $robots = 'NOINDEX,FOLLOW', string $action = 'catalog_category_view', array $query = []): void
    {
        $pool = $this->createStub(RobotsPool::class);
        $pool->method('resolveContext')->willReturnCallback(function (RobotsContext $context) use ($robots) {
            $this->asked[] = $context;

            return $robots;
        });

        $current = new CurrentEntity();
        if ($entity !== null) {
            $current->set(...$entity);
        }

        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('getQueryValue')->willReturn($query);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn('2');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getMetadata')->willReturn(['title' => 'x', 'robots' => $existing]);
        $pageConfig->method('setRobots')->willReturnCallback(function (string $value): void {
            $this->set[] = $value;
        });

        (new ApplyDefaultRobots($pool, $current, $request, $storeManager))->beforeGetRobots($pageConfig);
    }

    public function testFillsTheGapWithThePoolValueForTheEntity(): void
    {
        $this->apply([Resolver::ENTITY_CATEGORY, 7]);

        $this->assertCount(1, $this->asked);
        $this->assertSame([2, Resolver::ENTITY_CATEGORY, 7, 'catalog_category_view'], [
            $this->asked[0]->storeId, $this->asked[0]->entityType, $this->asked[0]->entityId, $this->asked[0]->fullActionName,
        ]);
        $this->assertSame(['NOINDEX,FOLLOW'], $this->set);
    }

    public function testPagesWithoutAnEntityPassActionAndQuery(): void
    {
        $this->apply(null, null, 'NOINDEX,FOLLOW', 'catalogsearch_result_index', ['q' => 'shirt']);

        $this->assertFalse($this->asked[0]->hasEntity());
        $this->assertSame('catalogsearch_result_index', $this->asked[0]->fullActionName);
        $this->assertSame(['q' => 'shirt'], $this->asked[0]->params);
        $this->assertSame(['NOINDEX,FOLLOW'], $this->set);
    }

    public function testRobotsSetByAnythingElseWins(): void
    {
        $this->apply([Resolver::ENTITY_CATEGORY, 7], 'INDEX,NOFOLLOW');

        $this->assertSame([], $this->asked);
        $this->assertSame([], $this->set);
    }

    public function testNoValueLeavesThePageAlone(): void
    {
        $this->apply([Resolver::ENTITY_PRODUCT, 3], null, null);

        $this->assertCount(1, $this->asked);
        $this->assertSame([], $this->set);
    }
}
