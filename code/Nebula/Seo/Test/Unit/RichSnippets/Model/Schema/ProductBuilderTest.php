<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use Nebula\Seo\RichSnippets\Model\GuestPrice;
use Nebula\Seo\RichSnippets\Model\ProductFacts;
use Nebula\Seo\RichSnippets\Model\Schema\ProductBuilder;
use Nebula\Seo\RichSnippets\Model\Schema\ProductLinks;
use PHPUnit\Framework\TestCase;

class ProductBuilderTest extends TestCase
{
    public function testOnePolicyPerCountryOnTheOffer(): void
    {
        $offer = $this->builder([
            ['country' => 'NL', 'category' => 'MerchantReturnFiniteReturnWindow', 'days' => 30,
                'method' => 'ReturnByMail', 'fees' => 'FreeReturn'],
            ['country' => 'DE', 'category' => 'MerchantReturnNotPermitted', 'days' => 0, 'method' => '', 'fees' => ''],
        ])->build()['offers'] ?? [];

        self::assertSame([
            [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => 'NL',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                'merchantReturnDays' => 30,
                'returnMethod' => 'https://schema.org/ReturnByMail',
                'returnFees' => 'https://schema.org/FreeReturn',
            ],
            [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => 'DE',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
            ],
        ], $offer['hasMerchantReturnPolicy'] ?? null);
    }

    public function testASinglePolicyIsAnObject(): void
    {
        $offer = $this->builder([
            ['country' => 'BE', 'category' => 'MerchantReturnUnlimitedWindow', 'days' => 0,
                'method' => 'ReturnInStore', 'fees' => ''],
        ])->build()['offers'] ?? [];

        self::assertSame([
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'BE',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnUnlimitedWindow',
            'returnMethod' => 'https://schema.org/ReturnInStore',
        ], $offer['hasMerchantReturnPolicy'] ?? null);
    }

    public function testNoPoliciesPrintsNone(): void
    {
        self::assertArrayNotHasKey('hasMerchantReturnPolicy', $this->builder([])->build()['offers'] ?? []);
    }

    public function testNoOfferNoPolicies(): void
    {
        $node = $this->builder(
            [['country' => 'NL', 'category' => 'MerchantReturnUnlimitedWindow', 'days' => 0, 'method' => '', 'fees' => '']],
            Config::OFFER_MODE_NEVER
        )->build();

        self::assertArrayNotHasKey('offers', $node ?? []);
    }

    /**
     * @param list<array<string, mixed>> $policies
     */
    private function builder(array $policies, string $offerMode = Config::OFFER_MODE_ALWAYS): ProductBuilder
    {
        $config = $this->createStub(Config::class);
        $config->method('isProductEnabled')->willReturn(true);
        $config->method('getOfferMode')->willReturn($offerMode);
        $config->method('getPriceValidDays')->willReturn(365);
        $config->method('getCondition')->willReturn('NewCondition');
        $config->method('showAvailability')->willReturn(false);
        $config->method('getReturnPolicies')->willReturn($policies);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getProductUrl')->willReturn('https://example.test/plank.html');
        $product->method('getName')->willReturn('Plank');
        $product->method('getSku')->willReturn('PL-1');
        $product->method('getImage')->willReturn('');
        $catalogHelper = $this->createStub(CatalogHelper::class);
        $catalogHelper->method('getProduct')->willReturn($product);

        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $store->method('getBaseCurrencyCode')->willReturn('EUR');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $guestPrice = $this->createStub(GuestPrice::class);
        $guestPrice->method('get')->willReturn(12.5);
        $displayPrice = $this->createStub(DisplayPrice::class);
        $displayPrice->method('amount')->willReturnCallback(static fn (Product $product, float $price): float => $price);
        $displayPrice->method('currency')->willReturn('EUR');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-10-27'));

        return $this->newBuilder(
            config: $config,
            catalogHelper: $catalogHelper,
            storeManager: $storeManager,
            guestPrice: $guestPrice,
            displayPrice: $displayPrice,
            timezone: $timezone
        );
    }

    /**
     * Named arguments for what the test controls; every other constructor dependency (added by later features)
     * is stubbed, so a new ProductBuilder argument does not touch this test.
     *
     * @param array<string, object> $named
     */
    private function newBuilder(mixed ...$named): ProductBuilder
    {
        $named['facts'] ??= new ProductFacts(
            $named['config'] ?? $this->createStub(Config::class),
            $named['guestPrice'] ?? $this->createStub(GuestPrice::class),
            $named['displayPrice'] ?? $this->createStub(DisplayPrice::class)
        );
        $args = [];
        foreach ((new \ReflectionClass(ProductBuilder::class))->getConstructor()->getParameters() as $param) {
            $args[$param->getName()] = $named[$param->getName()]
                ?? $this->stubFor($param->getType()->getName());
        }

        return new ProductBuilder(...$args);
    }

    /** A stub; the product links hand the node back untouched. */
    private function stubFor(string $class): object
    {
        $stub = $this->createStub($class);
        if ($stub instanceof ProductLinks) {
            $stub->method('merge')->willReturnArgument(0);
        }

        return $stub;
    }
}
