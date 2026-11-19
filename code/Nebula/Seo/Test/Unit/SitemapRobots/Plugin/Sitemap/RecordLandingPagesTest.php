<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Sitemap;

use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\SitemapItemInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Plugin\Sitemap\RecordLandingPages;
use PHPUnit\Framework\TestCase;

class RecordLandingPagesTest extends TestCase
{
    private EntityIndex $index;

    protected function setUp(): void
    {
        $this->index = new EntityIndex();
    }

    /**
     * @param array<string, int> $rewrites request path => landing page id
     */
    private function plugin(bool $enabled, array $rewrites): RecordLandingPages
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        $finder = $this->createStub(UrlFinderInterface::class);
        $finder->method('findOneByData')->willReturnCallback(function (array $data) use ($rewrites) {
            if ($data[UrlRewrite::ENTITY_TYPE] !== 'nebula-landing-page' || $data[UrlRewrite::STORE_ID] !== 3
                || !isset($rewrites[$data[UrlRewrite::REQUEST_PATH]])
            ) {
                return null;
            }
            $rewrite = $this->createStub(UrlRewrite::class);
            $rewrite->method('getEntityId')->willReturn($rewrites[$data[UrlRewrite::REQUEST_PATH]]);

            return $rewrite;
        });

        return new RecordLandingPages($config, $this->index, $finder);
    }

    private function item(string $url): SitemapItemInterface
    {
        $item = $this->createStub(SitemapItemInterface::class);
        $item->method('getUrl')->willReturn($url);

        return $item;
    }

    public function testRecordsEachLandingPageUrlAndKeepsTheItems(): void
    {
        $items = [$this->item('zomer-sale'), $this->item('gone')];

        $result = $this->plugin(true, ['zomer-sale' => 4])
            ->afterGetItems($this->createStub(ItemProviderInterface::class), $items, '3');

        self::assertSame($items, $result);
        self::assertSame([Provider::ENTITY_LANDING_PAGE, 4], $this->index->find(3, 'zomer-sale'));
        self::assertNull($this->index->find(3, 'gone'));
    }

    public function testRecordsNothingWhenSitemapAndRobotsIsOff(): void
    {
        $this->plugin(false, ['zomer-sale' => 4])
            ->afterGetItems($this->createStub(ItemProviderInterface::class), [$this->item('zomer-sale')], 3);

        self::assertNull($this->index->find(3, 'zomer-sale'));
    }
}
