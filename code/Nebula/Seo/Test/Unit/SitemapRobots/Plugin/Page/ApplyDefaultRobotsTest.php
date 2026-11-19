<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Page;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Resolver;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use Nebula\Seo\SitemapRobots\Plugin\Page\ApplyDefaultRobots;
use PHPUnit\Framework\TestCase;

class ApplyDefaultRobotsTest extends TestCase
{
    /** @var list<array{0: string, 1: int, 2: int}> */
    private array $asked = [];

    /** @var list<string> */
    private array $set = [];

    /**
     * @param array{0: string, 1: int}|null $entity What the observer recorded.
     * @param string|null $existing The robots value already on the page.
     */
    private function apply(?array $entity, ?string $existing = null, bool $enabled = true, ?string $robots = 'NOINDEX,FOLLOW'): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnCallback(static fn (?int $storeId) => $enabled && $storeId === 2);

        $resolver = $this->createStub(Resolver::class);
        $resolver->method('resolve')->willReturnCallback(function (string $type, int $id, int $storeId) use ($robots) {
            $this->asked[] = [$type, $id, $storeId];

            return $robots;
        });

        $current = new CurrentEntity();
        if ($entity !== null) {
            $current->set(...$entity);
        }

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn('2');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getMetadata')->willReturn(['title' => 'x', 'robots' => $existing]);
        $pageConfig->method('setRobots')->willReturnCallback(function (string $value): void {
            $this->set[] = $value;
        });

        (new ApplyDefaultRobots($config, $resolver, $current, $storeManager))->beforeGetRobots($pageConfig);
    }

    public function testFillsTheGapWithTheResolvedValue(): void
    {
        $this->apply([Resolver::ENTITY_CATEGORY, 7]);

        $this->assertSame([[Resolver::ENTITY_CATEGORY, 7, 2]], $this->asked);
        $this->assertSame(['NOINDEX,FOLLOW'], $this->set);
    }

    public function testRobotsSetByAnythingElseWins(): void
    {
        $this->apply([Resolver::ENTITY_CATEGORY, 7], 'INDEX,NOFOLLOW');

        $this->assertSame([], $this->asked);
        $this->assertSame([], $this->set);
    }

    public function testLeavesOtherPagesDisabledStoresAndEmptyDefaultsAlone(): void
    {
        $this->apply(null);
        $this->apply([Resolver::ENTITY_PRODUCT, 3], null, false);
        $this->assertSame([], $this->asked);

        $this->apply([Resolver::ENTITY_PRODUCT, 3], null, true, null);
        $this->assertSame([[Resolver::ENTITY_PRODUCT, 3, 2]], $this->asked);
        $this->assertSame([], $this->set);
    }
}
