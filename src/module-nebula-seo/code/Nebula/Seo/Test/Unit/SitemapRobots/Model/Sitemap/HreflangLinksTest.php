<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Sitemap;

use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Api\SitemapUrlAlternatesProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangLinks;
use PHPUnit\Framework\TestCase;

class HreflangLinksTest extends TestCase
{
    private const NL = ['store_id' => 1, 'hreflang_code' => 'nl-NL', 'url' => 'https://shop.test/a.html', 'is_x_default' => true];
    private const DE = ['store_id' => 3, 'hreflang_code' => 'de-DE', 'url' => 'https://shop.test/de/a.html', 'is_x_default' => false];

    /** @var list<array{string, int, int}> */
    private array $calls = [];

    /**
     * @param list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}> $alternates
     * @param array<string, SitemapUrlAlternatesProviderInterface> $urlProviders
     */
    private function links(
        EntityIndex $index,
        array $alternates,
        string $home = 'home',
        int|false $homeId = 2,
        array $urlProviders = []
    ): HreflangLinks {
        $provider = $this->createStub(Provider::class);
        $provider->method('getAlternates')->willReturnCallback(
            function (string $type, int $id, int $storeId) use ($alternates): array {
                $this->calls[] = [$type, $id, $storeId];
                return $alternates;
            }
        );

        $pages = $this->createStub(PageResource::class);
        $pages->method('checkIdentifier')->willReturnCallback(
            static fn (string $identifier): int|false => $identifier === 'home' ? $homeId : false
        );
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($home);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        $landingPages = $this->createStub(Provider::class);
        $landingPages->method('getAlternates')->willReturnCallback(
            function (string $type, int $id, int $storeId): array {
                $this->calls[] = ['landing provider', $id, $storeId];
                return [];
            }
        );

        return new HreflangLinks(
            $this->createStub(Config::class),
            $index,
            $provider,
            $pages,
            $scopeConfig,
            $escaper,
            $landingPages,
            $urlProviders
        );
    }

    public function testRendersOneLinkPerAlternatePlusXDefault(): void
    {
        $index = new EntityIndex();
        $index->add(1, 'a.html', Provider::ENTITY_PRODUCT, 42);

        $this->assertSame(
            '<xhtml:link rel="alternate" hreflang="nl-NL" href="https://shop.test/a.html"/>'
            . '<xhtml:link rel="alternate" hreflang="de-DE" href="https://shop.test/de/a.html"/>'
            . '<xhtml:link rel="alternate" hreflang="x-default" href="https://shop.test/a.html"/>',
            $this->links($index, [self::NL, self::DE])->render(1, 'a.html')
        );
        $this->assertSame([[Provider::ENTITY_PRODUCT, 42, 1]], $this->calls);
    }

    public function testNoXDefaultLinkWhenNoEntryCarriesIt(): void
    {
        $index = new EntityIndex();
        $index->add(1, 'a.html', Provider::ENTITY_CATEGORY, 7);

        $links = $this->links($index, [['is_x_default' => false] + self::NL, self::DE])->render(1, 'a.html');

        $this->assertStringNotContainsString('x-default', $links);
    }

    public function testNothingWithFewerThanTwoAlternates(): void
    {
        $index = new EntityIndex();
        $index->add(1, 'a.html', Provider::ENTITY_PRODUCT, 42);

        $this->assertSame('', $this->links($index, [self::NL])->render(1, 'a.html'));
    }

    public function testNothingForAnUnknownUrl(): void
    {
        $this->assertSame('', $this->links(new EntityIndex(), [self::NL, self::DE])->render(1, 'other.html'));
        $this->assertSame([], $this->calls);
    }

    public function testIndexIsPerStore(): void
    {
        $index = new EntityIndex();
        $index->add(1, 'a.html', Provider::ENTITY_PRODUCT, 42);

        $this->assertSame('', $this->links($index, [self::NL, self::DE])->render(3, 'a.html'));
        $index->reset(1);
        $this->assertNull($index->find(1, 'a.html'));
    }

    public function testStoreRootIsTheCmsHomePage(): void
    {
        $this->links(new EntityIndex(), [self::NL, self::DE], 'home|2')->render(1, '');

        $this->assertSame([[Provider::ENTITY_CMS_PAGE, 2, 1]], $this->calls);
    }

    public function testStoreRootWithoutAHomePageHasNoLinks(): void
    {
        $this->assertSame('', $this->links(new EntityIndex(), [self::NL, self::DE], 'home', false)->render(1, ''));
        $this->assertSame([], $this->calls);
    }

    public function testLandingPageAsksTheLandingPageProvider(): void
    {
        $index = new EntityIndex();
        $index->add(3, 'zomer-sale', Provider::ENTITY_LANDING_PAGE, 4);

        $links = $this->links($index, [
            ['store_id' => 3, 'hreflang_code' => 'nl-nl', 'url' => 'https://shop/nl/zomer-sale', 'is_x_default' => false],
            ['store_id' => 1, 'hreflang_code' => 'en-us', 'url' => 'https://shop/summer-sale', 'is_x_default' => true],
        ])->render(3, 'zomer-sale');

        self::assertSame('', $links);
        self::assertSame([['landing provider', 4, 3]], $this->calls);
    }

    /**
     * @param array<string, list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}>> $owned
     */
    private function urlProvider(string $name, array $owned): SitemapUrlAlternatesProviderInterface
    {
        $provider = $this->createStub(SitemapUrlAlternatesProviderInterface::class);
        $provider->method('getAlternates')->willReturnCallback(
            function (int $storeId, string $url) use ($name, $owned): ?array {
                $this->calls[] = [$name, $url, $storeId];
                return $owned[$url] ?? null;
            }
        );

        return $provider;
    }

    public function testUnrecordedUrlAsksTheUrlProvidersFirstAnswerWins(): void
    {
        $nl = ['url' => 'https://shop.test/a/kleur-rood.html'] + self::NL;
        $de = ['url' => 'https://shop.test/de/a/farbe-rot.html'] + self::DE;
        $links = $this->links(new EntityIndex(), [], 'home', 2, [
            'none' => $this->urlProvider('none', []),
            'filters' => $this->urlProvider('filters', ['a/kleur-rood.html' => [$nl, $de]]),
            'later' => $this->urlProvider('later', ['a/kleur-rood.html' => [self::NL, self::DE]]),
        ])->render(1, 'a/kleur-rood.html');

        $this->assertSame(
            '<xhtml:link rel="alternate" hreflang="nl-NL" href="https://shop.test/a/kleur-rood.html"/>'
            . '<xhtml:link rel="alternate" hreflang="de-DE" href="https://shop.test/de/a/farbe-rot.html"/>'
            . '<xhtml:link rel="alternate" hreflang="x-default" href="https://shop.test/a/kleur-rood.html"/>',
            $links
        );
        $this->assertSame([['none', 'a/kleur-rood.html', 1], ['filters', 'a/kleur-rood.html', 1]], $this->calls);
    }

    public function testAnOwnedUrlWithNoAlternatesStopsTheSearch(): void
    {
        $links = $this->links(new EntityIndex(), [], 'home', 2, [
            'filters' => $this->urlProvider('filters', ['a/kleur-rood.html' => []]),
            'later' => $this->urlProvider('later', ['a/kleur-rood.html' => [self::NL, self::DE]]),
        ])->render(1, 'a/kleur-rood.html');

        $this->assertSame('', $links);
        $this->assertSame([['filters', 'a/kleur-rood.html', 1]], $this->calls);
    }

    public function testRecordedEntitiesAndTheStoreRootNeverAskTheUrlProviders(): void
    {
        $index = new EntityIndex();
        $index->add(1, 'a.html', Provider::ENTITY_CATEGORY, 7);
        $urlProviders = ['filters' => $this->urlProvider('filters', ['a.html' => [], '' => []])];

        $this->links($index, [self::NL, self::DE], 'home', 2, $urlProviders)->render(1, 'a.html');
        $this->links($index, [self::NL, self::DE], 'home', false, $urlProviders)->render(1, '');

        $this->assertSame([[Provider::ENTITY_CATEGORY, 7, 1]], $this->calls);
    }
}
