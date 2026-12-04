<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Ard\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Ard\Model\Builder;
use Nebula\Seo\RichSnippets\Model\Config as RichSnippetsConfig;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\LinkProvider;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\SitemapLinks;
use PHPUnit\Framework\TestCase;

class BuilderTest extends TestCase
{
    private const BASE = 'https://Shop.test/nl/';

    /** The identifier grammar of the ARD entry schema (spec v0.91, ard-entry.schema.json). */
    private const URN_PATTERN = "/^urn:air:[a-zA-Z0-9.-]+:(?:[a-zA-Z0-9._~!$&'()*+,;=@\\/-]|%[0-9a-fA-F]{2})+"
        . "(:(?:[a-zA-Z0-9._~!$&'()*+,;=@\\/-]|%[0-9a-fA-F]{2})+)?$/";

    /**
     * @param array<string, mixed> $options name, code, summary, description, queries, categories,
     *     sitemaps, noindex (list of category ids), llms
     * @return array<string, mixed> The single entry.
     */
    private function entry(array $options = []): array
    {
        $json = $this->build($options);
        /** @var array{entries: list<array<string, mixed>>} $manifest */
        $manifest = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(1, $manifest['entries']);

        return $manifest['entries'][0];
    }

    /**
     * @param array<string, mixed> $options See entry().
     */
    private function build(array $options = []): string
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn($options['code'] ?? 'nl');
        $store->method('getBaseUrl')->willReturn(self::BASE);
        $store->method('getDefaultCurrencyCode')->willReturn('EUR');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['nebula_sitemap_robots/llms_txt/summary', 'store', 2, $options['summary'] ?? ''],
            ['nebula_sitemap_robots/ard/queries', 'store', 2, $options['queries'] ?? ''],
            ['general/locale/code', 'store', 2, 'nl_NL'],
        ]);
        $scopeConfig->method('isSetFlag')->willReturnMap([
            ['nebula_sitemap_robots/llms_txt/enabled', 'store', 2, $options['llms'] ?? false],
        ]);

        $richSnippetsConfig = $this->createStub(RichSnippetsConfig::class);
        $richSnippetsConfig->method('getOrganizationDescription')->willReturn($options['description'] ?? '');
        $storeIdentity = $this->createStub(StoreIdentity::class);
        $storeIdentity->method('getName')->willReturn($options['name'] ?? 'Garden Shop');

        $linkProvider = $this->createStub(LinkProvider::class);
        $linkProvider->method('getTopCategories')->willReturn($options['categories'] ?? []);
        $sitemapLinks = $this->createStub(SitemapLinks::class);
        $sitemapLinks->method('forStore')->willReturn($options['sitemaps'] ?? []);

        $noindex = $options['noindex'] ?? [];
        $indexability = $this->createStub(IndexabilityResolverInterface::class);
        $indexability->method('isIndexable')->willReturnCallback(
            static fn (string $type, int $id, int $storeId): bool => $storeId === 2 && !in_array($id, $noindex, true)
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
     * @return array{id: int, parent_id: int, name: string, url: string}
     */
    private static function category(int $id, string $name): array
    {
        return ['id' => $id, 'parent_id' => 2, 'name' => $name, 'url' => self::BASE . strtolower($name) . '.html'];
    }

    public function testEntryHasTheRequiredArdTermsAndInlineData(): void
    {
        $entry = $this->entry([
            'summary' => 'Plants and <b>tools</b> for the garden.',
            'categories' => [self::category(10, 'Plants'), self::category(11, 'Tools')],
            'sitemaps' => ['https://shop.test/sitemap-nl.xml'],
            'llms' => true,
        ]);

        self::assertSame('urn:air:shop.test:nl:storefront', $entry['identifier']);
        self::assertMatchesRegularExpression(self::URN_PATTERN, $entry['identifier']);
        self::assertSame('Garden Shop', $entry['displayName']);
        self::assertSame(Builder::ENTRY_TYPE, $entry['type']);
        self::assertStringStartsWith('application/', $entry['type']);
        self::assertSame('Plants and tools for the garden.', $entry['description']);
        self::assertArrayNotHasKey('url', $entry);
        self::assertSame([
            'name' => 'Garden Shop',
            'url' => self::BASE,
            'locale' => 'nl_NL',
            'currency' => 'EUR',
            'categories' => [
                ['name' => 'Plants', 'url' => self::BASE . 'plants.html'],
                ['name' => 'Tools', 'url' => self::BASE . 'tools.html'],
            ],
            'sitemaps' => ['https://shop.test/sitemap-nl.xml'],
            'llmsTxt' => self::BASE . 'llms.txt',
        ], $entry['data']);
    }

    public function testGeneratedQueriesStayWithinTwoToFive(): void
    {
        $none = $this->entry()['representativeQueries'];
        self::assertSame(['What does Garden Shop sell?', 'Where can I shop at Garden Shop online?'], $none);

        $many = $this->entry([
            'categories' => array_map(
                static fn (int $id): array => self::category($id, 'Cat' . $id),
                range(1, 6)
            ),
        ])['representativeQueries'];
        self::assertSame(
            ['What does Garden Shop sell?', 'Cat1 at Garden Shop', 'Cat2 at Garden Shop', 'Cat3 at Garden Shop'],
            $many
        );
    }

    public function testConfiguredQueriesWinAndAreCappedAtFive(): void
    {
        $queries = $this->entry(['queries' => "a\n\n b \r\nc\nd\ne\nf"])['representativeQueries'];

        self::assertSame(['a', 'b', 'c', 'd', 'e'], $queries);
    }

    public function testOneConfiguredQueryIsToppedUp(): void
    {
        $queries = $this->entry(['queries' => 'Do you ship to Belgium?'])['representativeQueries'];

        self::assertSame(
            ['Do you ship to Belgium?', 'What does Garden Shop sell?', 'Where can I shop at Garden Shop online?'],
            $queries
        );
    }

    public function testNoindexCategoriesAndLlmsTxtOffAreLeftOut(): void
    {
        $entry = $this->entry([
            'categories' => [self::category(10, 'Plants'), self::category(11, 'Sale')],
            'noindex' => [11],
        ]);

        self::assertSame([['name' => 'Plants', 'url' => self::BASE . 'plants.html']], $entry['data']['categories']);
        self::assertArrayNotHasKey('llmsTxt', $entry['data']);
        self::assertArrayNotHasKey('description', $entry);
    }

    public function testEmptyNameFallsBackToTheHostAndOddCodesStayValid(): void
    {
        $entry = $this->entry(['name' => ' ', 'code' => 'b2b store']);

        self::assertSame('shop.test', $entry['displayName']);
        self::assertSame('urn:air:shop.test:b2b%20store:storefront', $entry['identifier']);
        self::assertMatchesRegularExpression(self::URN_PATTERN, $entry['identifier']);
    }

    public function testOutputIsPrettyJsonWithUnescapedSlashes(): void
    {
        $json = $this->build();

        self::assertStringEndsWith("}\n", $json);
        self::assertStringContainsString('"url": "https://Shop.test/nl/"', $json);
    }
}
