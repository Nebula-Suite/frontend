<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Model\Hreflang;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Canonical\Model\Hreflang\HeadAlternates;
use Nebula\Seo\Canonical\Model\Hreflang\ProHreflang;
use Nebula\Seo\Canonical\Model\Hreflang\SelfCanonicalRule;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use PHPUnit\Framework\TestCase;

class HeadAlternatesTest extends TestCase
{
    private const ALTERNATES = [
        ['store_id' => 1, 'hreflang_code' => 'en-GB', 'url' => 'https://shop.test/en/bag.html', 'is_x_default' => true],
        ['store_id' => 2, 'hreflang_code' => 'nl-NL', 'url' => 'https://shop.test/nl/tas.html', 'is_x_default' => false],
    ];

    public function testAddsEveryAlternateAndXDefault(): void
    {
        $assets = $this->collect(entity: ['catalog_product', 7]);

        self::assertSame([
            ['https://shop.test/en/bag.html', 'en-GB', 'nebula_seo_hreflang_en-GB'],
            ['https://shop.test/nl/tas.html', 'nl-NL', 'nebula_seo_hreflang_nl-NL'],
            ['https://shop.test/en/bag.html', 'x-default', 'nebula_seo_hreflang_x-default'],
        ], $assets);
    }

    public function testNothingWithoutEntity(): void
    {
        self::assertSame([], $this->collect(entity: null));
    }

    public function testNothingWhenDisabled(): void
    {
        self::assertSame([], $this->collect(entity: ['cms_page', 2], enabled: false));
    }

    public function testNothingWhenProPrintsHreflang(): void
    {
        self::assertSame([], $this->collect(entity: ['catalog_category', 3], pro: true));
    }

    public function testNothingOnLaterPage(): void
    {
        self::assertSame([], $this->collect(entity: ['catalog_category', 3], query: ['p' => '2']));
    }

    public function testLaterPageWhenSelfCanonicalOnlyIsOff(): void
    {
        self::assertCount(3, $this->collect(entity: ['catalog_category', 3], query: ['p' => '2'], selfOnly: false));
    }

    public function testNothingForSingleStore(): void
    {
        self::assertSame([], $this->collect(entity: ['catalog_product', 7], alternates: [self::ALTERNATES[0]]));
    }

    /**
     * @param array{0: string, 1: int}|null $entity
     * @param array<string, string> $query
     * @param list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}> $alternates
     * @return list<array{string, string, string}> URL, hreflang and asset name per added asset.
     */
    private function collect(
        ?array $entity,
        bool $enabled = true,
        bool $pro = false,
        array $query = [],
        bool $selfOnly = true,
        array $alternates = self::ALTERNATES
    ): array {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('isHreflangSelfCanonicalOnly')->willReturn($selfOnly);

        $proHreflang = $this->createMock(ProHreflang::class);
        $proHreflang->method('isActive')->willReturn($pro);

        $currentEntity = new CurrentEntity();
        if ($entity !== null) {
            $currentEntity->set(...$entity);
        }

        $rule = $this->createMock(SelfCanonicalRule::class);
        $rule->method('isSelfCanonical')->willReturnCallback(
            static fn (array $params): bool => (int) ($params['p'] ?? 1) <= 1
        );

        $provider = $this->createMock(HreflangAlternatesProviderInterface::class);
        $provider->method('getAlternates')->willReturn($alternates);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $request = $this->createMock(HttpRequest::class);
        $request->method('getQueryValue')->willReturn($query);

        $added = [];
        $pageConfig = $this->createMock(PageConfig::class);
        $pageConfig->method('addRemotePageAsset')->willReturnCallback(
            function (string $url, string $type, array $properties, string $name) use (&$added, $pageConfig) {
                self::assertSame(HeadAlternates::CONTENT_TYPE, $type);
                self::assertSame('alternate', $properties['attributes']['rel']);
                $added[] = [$url, $properties['attributes']['hreflang'], $name];

                return $pageConfig;
            }
        );

        $head = new HeadAlternates($config, $proHreflang, $currentEntity, $rule, $provider, $storeManager, $request);
        $head->apply($pageConfig);
        $head->apply($pageConfig);

        return $added;
    }
}
