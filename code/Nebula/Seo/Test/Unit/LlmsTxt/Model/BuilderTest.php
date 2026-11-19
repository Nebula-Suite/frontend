<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\LlmsTxt\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\LlmsTxt\Model\Builder;
use Nebula\Seo\RichSnippets\Model\Config as RichSnippetsConfig;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\LinkProvider;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\SitemapLinks;
use PHPUnit\Framework\TestCase;

class BuilderTest extends TestCase
{
    private const BASE = 'https://shop.test/nl/';

    /**
     * @param array<string, mixed> $options name, summary, description, pages, chosen, categories,
     *     sitemaps, noindex (list of "type:id"), contact
     */
    private function build(array $options = []): string
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $store->method('getBaseUrl')->willReturn(self::BASE);
        $store->method('getUrl')->willReturn(self::BASE . 'contact/');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['nebula_sitemap_robots/llms_txt/summary', 'store', 2, $options['summary'] ?? ''],
            ['nebula_sitemap_robots/llms_txt/pages', 'store', 2, $options['chosen'] ?? ''],
        ]);
        $scopeConfig->method('isSetFlag')->willReturn($options['contact'] ?? false);

        $richSnippetsConfig = $this->createStub(RichSnippetsConfig::class);
        $richSnippetsConfig->method('getOrganizationDescription')->willReturn($options['description'] ?? '');
        $storeIdentity = $this->createStub(StoreIdentity::class);
        $storeIdentity->method('getName')->willReturn($options['name'] ?? 'Garden Shop');

        $linkProvider = $this->createStub(LinkProvider::class);
        $linkProvider->method('getTopCategories')->willReturn($options['categories'] ?? []);
        $linkProvider->method('getPages')->willReturn($options['pages'] ?? []);
        $sitemapLinks = $this->createStub(SitemapLinks::class);
        $sitemapLinks->method('forStore')->willReturn($options['sitemaps'] ?? []);

        $noindex = $options['noindex'] ?? [];
        $indexability = $this->createStub(IndexabilityResolverInterface::class);
        $indexability->method('isIndexable')->willReturnCallback(
            static fn (string $type, int $id, int $storeId): bool => $storeId === 2 && !in_array("$type:$id", $noindex, true)
        );

        return (new Builder(
            new Config($scopeConfig),
            $richSnippetsConfig,
            $storeIdentity,
            $linkProvider,
            $sitemapLinks,
            $indexability,
            $storeManager,
            $scopeConfig
        ))->build();
    }

    /**
     * @return array{id: int, identifier: string, title: string, url: string}
     */
    private static function page(int $id, string $identifier, string $title): array
    {
        return ['id' => $id, 'identifier' => $identifier, 'title' => $title, 'url' => self::BASE . $identifier];
    }

    public function testFullFileFollowsTheLlmstxtFormat(): void
    {
        $text = $this->build([
            'summary' => "Garden tools\nfor professionals.",
            'chosen' => 'returns,shipping|7',
            'categories' => [
                ['id' => 3, 'parent_id' => 2, 'name' => 'Tools', 'url' => self::BASE . 'tools.html'],
                ['id' => 4, 'parent_id' => 2, 'name' => 'Seeds [new]', 'url' => self::BASE . 'seeds.html'],
            ],
            'pages' => [
                self::page(5, 'about-us', 'About us'),
                self::page(6, 'returns', 'Returns'),
                self::page(7, 'shipping', 'Shipping'),
            ],
            'sitemaps' => [self::BASE . 'media/sitemap/sitemap_nl.xml'],
            'contact' => true,
        ]);

        self::assertSame(<<<'MD'
            # Garden Shop

            > Garden tools for professionals.

            ## Categories

            - [Tools](https://shop.test/nl/tools.html)
            - [Seeds \[new\]](https://shop.test/nl/seeds.html)

            ## Store Information

            - [Returns](https://shop.test/nl/returns)
            - [Shipping](https://shop.test/nl/shipping)
            - [Contact Us](https://shop.test/nl/contact/)

            ## Sitemap

            - [sitemap_nl.xml](https://shop.test/nl/media/sitemap/sitemap_nl.xml)

            ## Optional

            - [About us](https://shop.test/nl/about-us)

            MD, $text);
        self::assertSame(1, preg_match_all('/^# /m', $text));
    }

    public function testNoindexPagesAndCategoriesAreLeftOut(): void
    {
        $text = $this->build([
            'chosen' => 'shipping',
            'categories' => [
                ['id' => 3, 'parent_id' => 2, 'name' => 'Tools', 'url' => self::BASE . 'tools.html'],
                ['id' => 4, 'parent_id' => 2, 'name' => 'Hidden', 'url' => self::BASE . 'hidden.html'],
            ],
            'pages' => [self::page(7, 'shipping', 'Shipping'), self::page(8, 'old', 'Old page')],
            'noindex' => ['catalog_category:4', 'cms_page:7', 'cms_page:8'],
        ]);

        self::assertStringContainsString('[Tools]', $text);
        self::assertStringNotContainsString('Hidden', $text);
        self::assertStringNotContainsString('Shipping', $text);
        self::assertStringNotContainsString('Old page', $text);
        self::assertStringNotContainsString('## Store Information', $text);
        self::assertStringNotContainsString('## Optional', $text);
    }

    public function testSummaryFallsBackToTheOrganizationDescription(): void
    {
        self::assertStringContainsString(
            "\n> Tools since 1920.\n",
            $this->build(['description' => '<p>Tools since 1920.</p>'])
        );
        self::assertStringNotContainsString('>', $this->build());
    }

    public function testRelativeLinksAreLeftOut(): void
    {
        $text = $this->build([
            'categories' => [['id' => 3, 'parent_id' => 2, 'name' => 'Tools', 'url' => '/tools.html']],
        ]);

        self::assertSame("# Garden Shop\n", $text);
    }

    public function testEmptyNameUsesTheHost(): void
    {
        self::assertSame("# shop.test\n", $this->build(['name' => ' ']));
    }
}
