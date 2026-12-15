<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Hreflang;

use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Config\Source\Scope;
use Nebula\Seo\SitemapRobots\Model\Hreflang\EntityUrlResolver;
use Nebula\Seo\SitemapRobots\Model\Hreflang\HreflangCode;
use Nebula\Seo\SitemapRobots\Model\Hreflang\StoreLocaleAlternatesProvider;
use PHPUnit\Framework\TestCase;

class StoreLocaleAlternatesProviderTest extends TestCase
{
    /**
     * Stores: id => [website, active, locale, url or null]. Website 1 defaults to store 1.
     *
     * @param array<int, array{int, bool, string, ?string}> $stores
     */
    private function provider(array $stores, string $scope = Scope::WEBSITE, ?int $xDefault = null): Provider
    {
        $storeMocks = [];
        foreach ($stores as $id => [$websiteId, $active]) {
            $store = $this->createStub(Store::class);
            $store->method('getId')->willReturn($id);
            $store->method('getWebsiteId')->willReturn($websiteId);
            $store->method('getIsActive')->willReturn($active);
            $storeMocks[$id] = $store;
        }

        $website = $this->createStub(Website::class);
        $website->method('getDefaultGroupId')->willReturn(1);
        $group = $this->createStub(Group::class);
        $group->method('getDefaultStoreId')->willReturn(1);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($storeMocks);
        $storeManager->method('getStore')->willReturnCallback(fn (int $id) => $storeMocks[$id]);
        $storeManager->method('getWebsite')->willReturn($website);
        $storeManager->method('getGroup')->willReturn($group);

        $config = $this->createStub(Config::class);
        $config->method('getHreflangScope')->willReturn($scope);
        $config->method('getXDefaultStoreId')->willReturn($xDefault);

        $code = $this->createStub(HreflangCode::class);
        $code->method('forStore')->willReturnCallback(fn (int $id) => $stores[$id][2]);

        $urls = $this->createStub(EntityUrlResolver::class);
        $urls->method('resolve')->willReturnCallback(fn (string $type, int $entity, int $id) => $stores[$id][3]);

        return new StoreLocaleAlternatesProvider($config, $storeManager, $code, $urls);
    }

    /**
     * @param list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}> $set
     * @return array<string, string>
     */
    private function codes(array $set): array
    {
        $codes = [];
        foreach ($set as $entry) {
            $codes[$entry['hreflang_code']] = $entry['url'] . ($entry['is_x_default'] ? ' x' : '');
        }
        ksort($codes);

        return $codes;
    }

    public function testLinksActiveStoresOfTheSameWebsiteAndMarksTheDefaultAsXDefault(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            2 => [1, true, 'de-DE', 'https://shop/de/p'],
            3 => [1, false, 'fr-FR', 'https://shop/fr/p'],
            4 => [2, true, 'en-GB', 'https://other/p'],
        ])->getAlternates(Provider::ENTITY_PRODUCT, 7, 2);

        self::assertSame(['de-DE' => 'https://shop/de/p', 'nl-NL' => 'https://shop/p x'], $this->codes($set));
    }

    public function testGlobalScopeAddsOtherWebsites(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            4 => [2, true, 'en-GB', 'https://other/p'],
        ], Scope::GLOBAL)->getAlternates(Provider::ENTITY_PRODUCT, 7, 1);

        self::assertSame(['en-GB' => 'https://other/p', 'nl-NL' => 'https://shop/p x'], $this->codes($set));
    }

    public function testSharedCodeKeepsTheCurrentStore(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            5 => [1, true, 'nl-NL', 'https://garnica/p'],
        ])->getAlternates(Provider::ENTITY_PRODUCT, 7, 5);

        self::assertSame(['nl-NL' => 'https://garnica/p'], $this->codes($set));
    }

    public function testSharedUrlKeepsOneEntryAndTheXDefaultFlag(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            2 => [1, true, 'nl-BE', 'https://shop/p'],
        ])->getAlternates(Provider::ENTITY_PRODUCT, 7, 2);

        self::assertSame(['nl-BE' => 'https://shop/p x'], $this->codes($set));
    }

    public function testConfiguredXDefaultWins(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            2 => [1, true, 'en-GB', 'https://shop/en/p'],
        ], Scope::WEBSITE, 2)->getAlternates(Provider::ENTITY_PRODUCT, 7, 1);

        self::assertSame(['en-GB' => 'https://shop/en/p x', 'nl-NL' => 'https://shop/p'], $this->codes($set));
    }

    public function testNoUrlInTheCurrentStoreGivesNoSet(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', null],
            2 => [1, true, 'de-DE', 'https://shop/de/p'],
        ])->getAlternates(Provider::ENTITY_PRODUCT, 7, 1);

        self::assertSame([], $set);
    }

    public function testStoreWithoutLocaleIsSkipped(): void
    {
        $set = $this->provider([
            1 => [1, true, 'nl-NL', 'https://shop/p'],
            2 => [1, true, '', 'https://shop/x/p'],
        ])->getAlternates(Provider::ENTITY_PRODUCT, 7, 1);

        self::assertSame(['nl-NL' => 'https://shop/p x'], $this->codes($set));
    }
}
