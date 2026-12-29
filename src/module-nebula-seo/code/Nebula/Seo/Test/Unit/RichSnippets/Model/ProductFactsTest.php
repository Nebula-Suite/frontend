<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Bundle\Model\Product\Type as Bundle;
use Magento\Bundle\Model\ResourceModel\Selection\Collection as SelectionCollection;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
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

class ProductFactsTest extends TestCase
{
    private const ATTRIBUTES = [
        'description' => ['textarea', '<p>Solid &amp; oiled</p>  oak'],
        'manufacturer' => ['select', 'Gouw'],
        'ean' => ['text', '8712345678906'],
        'mpn' => ['text', 'GW-100'],
    ];

    public function testJsonLdPrintsTheSameFactsAsTheService(): void
    {
        $store = $this->store(1, 1);
        $product = $this->product();
        $facts = $this->facts($this->config(), $this->guestPrice(10.0), $this->displayPrice());

        $node = $this->builder($facts, $product, $store)->build();
        $shown = $facts->shownPrice($product, (float) $facts->guestPrice($product, $store), $store);

        self::assertSame('Solid & oiled oak', $facts->description($product, $store));
        self::assertSame($facts->description($product, $store), $node['description']);
        self::assertSame($facts->brand($product, $store), $node['brand']['name']);
        self::assertSame($facts->gtin($product, $store), $node['gtin']);
        self::assertSame($facts->mpn($product, $store), $node['mpn']);
        self::assertSame('12.10', $shown['amount']);
        self::assertSame($shown['amount'], $node['offers']['price']);
        self::assertSame($shown['currency'], $node['offers']['priceCurrency']);
        self::assertSame(
            $facts->isInStock($product) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            $node['offers']['availability']
        );
    }

    public function testFactsReadTheGivenStoreNotTheCurrentOne(): void
    {
        $store = $this->store(4, 3);
        $config = $this->createMock(Config::class);
        $config->expects(self::once())->method('getBrandAttribute')->with(4)->willReturn('manufacturer');
        $guestPrice = $this->createMock(GuestPrice::class);
        $guestPrice->expects(self::once())->method('getMany')->with([9], 3)->willReturn([9 => 20.0]);
        $displayPrice = $this->createMock(DisplayPrice::class);
        $displayPrice->expects(self::once())->method('amount')
            ->with(self::anything(), 20.0, $store)->willReturn(24.2);
        $displayPrice->expects(self::once())->method('currency')->with($store)->willReturn('USD');
        $facts = $this->facts($config, $guestPrice, $displayPrice);
        $product = $this->product();

        self::assertSame('Gouw', $facts->brand($product, $store));
        self::assertSame([9 => 20.0], $facts->guestPrices([$product], $store));
        self::assertSame(['amount' => '24.20', 'currency' => 'USD'], $facts->shownPrice($product, 20.0, $store));
    }

    public function testGroupedProductIsTaxedAsItsCheapestItem(): void
    {
        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProducts')->willReturn([$this->item(11, 0), $this->item(12, 2)]);
        $facts = $this->parentFacts([11 => 40.0, 12 => 10.0]);
        $parent = $this->parentProduct($type, []);
        $store = $this->store(1, 1);

        self::assertSame(['amount' => '12.10', 'currency' => 'EUR'], $facts->offerPrice($parent, 10.0, $store));
        self::assertSame($facts->offerPrice($parent, 10.0, $store), $facts->shownPrice($parent, 10.0, $store));
    }

    public function testGroupedProductIgnoresItsOwnTaxClass(): void
    {
        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProducts')->willReturn([$this->item(11, 0)]);
        $parent = $this->parentProduct($type, ['tax_class_id' => '2']);

        self::assertSame(
            '10.00',
            $this->parentFacts([11 => 10.0])->offerPrice($parent, 10.0, $this->store(1, 1))['amount'] ?? null
        );
    }

    public function testGroupedProductWithDifferentlyTaxedCheapestItemsHasNoOfferPrice(): void
    {
        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProducts')->willReturn([$this->item(11, 0), $this->item(12, 2)]);
        $facts = $this->parentFacts([11 => 10.0, 12 => 10.0]);

        self::assertNull($facts->offerPrice($this->parentProduct($type, []), 10.0, $this->store(1, 1)));
    }

    public function testDynamicBundleIsTaxedAsItsItems(): void
    {
        $facts = $this->parentFacts([]);
        $bundle = $this->parentProduct($this->bundleType([$this->item(11, 2), $this->item(12, 2)]), ['price_type' => '0']);

        self::assertSame(['amount' => '12.10', 'currency' => 'EUR'], $facts->offerPrice($bundle, 10.0, $this->store(1, 1)));
    }

    public function testDynamicBundleSkipsDisabledAndSoldOutSelections(): void
    {
        $facts = $this->parentFacts([]);
        $bundle = $this->parentProduct(
            $this->bundleType([
                $this->item(11, 2),
                $this->item(12, 0, false),
                $this->item(13, 0, true, false),
            ]),
            ['price_type' => '0']
        );

        self::assertSame('12.10', $facts->offerPrice($bundle, 10.0, $this->store(1, 1))['amount'] ?? null);
    }

    public function testSoldOutDynamicBundleIsStillTaxedAsItsEnabledSelections(): void
    {
        $facts = $this->parentFacts([]);
        $bundle = $this->parentProduct(
            $this->bundleType([$this->item(11, 2, true, false), $this->item(12, 0, false)]),
            ['price_type' => '0']
        );

        self::assertSame('12.10', $facts->offerPrice($bundle, 10.0, $this->store(1, 1))['amount'] ?? null);
    }

    public function testDynamicBundleIgnoresItsOwnTaxClass(): void
    {
        $facts = $this->parentFacts([]);
        $bundle = $this->parentProduct(
            $this->bundleType([$this->item(11, 2), $this->item(12, 0)]),
            ['price_type' => '0', 'tax_class_id' => '2']
        );
        $store = $this->store(1, 1);

        self::assertNull($facts->offerPrice($bundle, 10.0, $store));
        self::assertSame('12.10', $facts->shownPrice($bundle, 10.0, $store)['amount']);
    }

    public function testDifferentlyTaxedItemsKeepThePriceWhenTaxDoesNotShow(): void
    {
        $displayPrice = $this->createStub(DisplayPrice::class);
        $displayPrice->method('amount')->willReturnArgument(1);
        $displayPrice->method('currency')->willReturn('EUR');
        $facts = $this->facts($this->config(), $this->guestPrice(10.0), $displayPrice);
        $bundle = $this->parentProduct($this->bundleType([$this->item(11, 2), $this->item(12, 0)]), ['price_type' => '0']);

        self::assertSame('10.00', $facts->offerPrice($bundle, 10.0, $this->store(1, 1))['amount'] ?? null);
    }

    public function testFixedPriceBundleKeepsItsOwnTaxClass(): void
    {
        $facts = $this->parentFacts([]);
        $bundle = $this->parentProduct(
            $this->bundleType([$this->item(11, 0)]),
            ['price_type' => '1', 'tax_class_id' => '2']
        );

        self::assertSame('12.10', $facts->offerPrice($bundle, 10.0, $this->store(1, 1))['amount'] ?? null);
    }

    public function testJsonLdLeavesTheOfferOutWithoutASinglePrice(): void
    {
        $facts = $this->createStub(ProductFacts::class);
        $facts->method('guestPrice')->willReturn(10.0);
        $facts->method('offerPrice')->willReturn(null);

        $node = $this->builder($facts, $this->product(), $this->store(1, 1))->build();

        self::assertNull($node);
    }

    /** 21% tax on top for tax class 2, none otherwise. */
    private function parentFacts(array $itemPrices): ProductFacts
    {
        $guestPrice = $this->createStub(GuestPrice::class);
        $guestPrice->method('getMany')->willReturn($itemPrices);
        $displayPrice = $this->createStub(DisplayPrice::class);
        $displayPrice->method('amount')->willReturnCallback(
            static fn (Product $product, float $price): float
                => (int) $product->getData('tax_class_id') === 2 ? round($price * 1.21, 2) : $price
        );
        $displayPrice->method('currency')->willReturn('EUR');

        return $this->facts($this->config(), $guestPrice, $displayPrice);
    }

    private function item(int $id, int $taxClassId, bool $enabled = true, bool $salable = true): Product
    {
        $item = $this->createStub(Product::class);
        $item->method('getStatus')->willReturn($enabled ? Status::STATUS_ENABLED : Status::STATUS_DISABLED);
        $item->method('isSalable')->willReturn($enabled && $salable);
        $item->method('getId')->willReturn($id);
        $item->method('getData')->willReturn($taxClassId);

        return $item;
    }

    /**
     * @param list<Product> $items
     */
    private function bundleType(array $items): Bundle
    {
        $selections = $this->createStub(SelectionCollection::class);
        $selections->method('getItems')->willReturn($items);
        $type = $this->createStub(Bundle::class);
        $type->method('getOptionsIds')->willReturn([1]);
        $type->method('getSelectionsCollection')->willReturn($selections);

        return $type;
    }

    /**
     * @param array<string, string> $data
     */
    private function parentProduct(Grouped|Bundle $type, array $data): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($type);
        $product->method('getData')->willReturnCallback(static fn (string $key = ''): mixed => $data[$key] ?? null);

        return $product;
    }

    public function testDescriptionSurvivesTheReviewBlockClearingIt(): void
    {
        $store = $this->store(1, 1);
        $product = $this->product(self::ATTRIBUTES, ['description']);
        $facts = $this->facts($this->config(), $this->guestPrice(10.0), $this->displayPrice());

        $node = $this->builder($facts, $product, $store)->build();

        self::assertNull($product->getData('description'));
        self::assertSame('Solid & oiled oak', $facts->description($product, $store));
        self::assertSame('Solid & oiled oak', $node['description']);
    }

    public function testDescriptionIsCutToTheSchemaLimit(): void
    {
        $product = $this->product(['description' => ['textarea', str_repeat('a', ProductFacts::DESCRIPTION_MAX_LENGTH + 10)]]);
        $facts = $this->facts($this->config(), $this->guestPrice(1.0), $this->displayPrice());

        self::assertSame(ProductFacts::DESCRIPTION_MAX_LENGTH, mb_strlen($facts->description($product, $this->store(1, 1))));
    }

    public function testUnmappedOrMissingAttributesGiveEmptyText(): void
    {
        $facts = $this->facts($this->config(), $this->guestPrice(1.0), $this->displayPrice());
        $product = $this->product();

        self::assertSame('', $facts->attributeText($product, null));
        self::assertSame('', $facts->attributeText($product, 'not_an_attribute'));
    }

    private function facts(Config $config, GuestPrice $guestPrice, DisplayPrice $displayPrice): ProductFacts
    {
        return new ProductFacts($config, $guestPrice, $displayPrice);
    }

    private function config(): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isProductEnabled')->willReturn(true);
        $config->method('getOfferMode')->willReturn(Config::OFFER_MODE_ALWAYS);
        $config->method('getPriceValidDays')->willReturn(365);
        $config->method('getCondition')->willReturn('NewCondition');
        $config->method('showAvailability')->willReturn(true);
        $config->method('getDescriptionAttribute')->willReturn('description');
        $config->method('getBrandAttribute')->willReturn('manufacturer');
        $config->method('getGtinAttribute')->willReturn('ean');
        $config->method('getMpnAttribute')->willReturn('mpn');

        return $config;
    }

    private function guestPrice(float $price): GuestPrice
    {
        $guestPrice = $this->createStub(GuestPrice::class);
        $guestPrice->method('get')->willReturn($price);
        $guestPrice->method('getMany')->willReturnCallback(
            static fn (array $ids): array => array_fill_keys($ids, $price)
        );

        return $guestPrice;
    }

    /** 21% tax on top, euro display currency. */
    private function displayPrice(): DisplayPrice
    {
        $displayPrice = $this->createStub(DisplayPrice::class);
        $displayPrice->method('amount')->willReturnCallback(static fn (Product $product, float $price): float => round($price * 1.21, 2));
        $displayPrice->method('currency')->willReturn('EUR');

        return $displayPrice;
    }

    private function store(int $id, int $websiteId): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn($id);
        $store->method('getWebsiteId')->willReturn($websiteId);

        return $store;
    }

    /**
     * @param array<string, array{string, string}> $attributes code => [frontend input, value]
     * @param list<string> $cleared codes whose current value is cleared in memory, as Magento_Review does
     *     to short_description on the product page, while the loaded value stays in the original data
     */
    private function product(array $attributes = self::ATTRIBUTES, array $cleared = []): Product
    {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturnCallback(function (string $code) use ($attributes) {
            if (!isset($attributes[$code])) {
                return false;
            }
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getFrontendInput')->willReturn($attributes[$code][0]);

            return $attribute;
        });
        $values = array_map(static fn (array $attribute): string => $attribute[1], $attributes);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(9);
        $product->method('getSku')->willReturn('GW-100');
        $product->method('getName')->willReturn('Oak table');
        $product->method('getProductUrl')->willReturn('https://example.test/oak-table.html');
        $product->method('isSalable')->willReturn(true);
        $product->method('getResource')->willReturn($resource);
        $product->method('getData')->willReturnCallback(
            static fn (string $code) => in_array($code, $cleared, true) ? null : ($values[$code] ?? null)
        );
        $product->method('getOrigData')->willReturnCallback(static fn (string $code) => $values[$code] ?? null);
        $product->method('getAttributeText')->willReturnCallback(static fn (string $code) => $values[$code] ?? false);

        return $product;
    }

    private function builder(ProductFacts $facts, Product $product, Store $store): ProductBuilder
    {
        $catalogHelper = $this->createStub(CatalogHelper::class);
        $catalogHelper->method('getProduct')->willReturn($product);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-11-21'));
        $links = $this->createStub(ProductLinks::class);
        $links->method('merge')->willReturnArgument(0);
        $named = [
            'config' => $this->config(),
            'catalogHelper' => $catalogHelper,
            'storeManager' => $storeManager,
            'facts' => $facts,
            'timezone' => $timezone,
            'links' => $links,
        ];

        $args = [];
        foreach ((new \ReflectionClass(ProductBuilder::class))->getConstructor()->getParameters() as $param) {
            $args[$param->getName()] = $named[$param->getName()] ?? $this->createStub($param->getType()->getName());
        }

        return new ProductBuilder(...$args);
    }
}
