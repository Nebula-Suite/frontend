<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use Nebula\Seo\RichSnippets\Model\GuestPrice;
use Nebula\Seo\RichSnippets\Model\ProductFacts;
use Nebula\Seo\RichSnippets\Model\ProductRelations;
use Nebula\Seo\RichSnippets\Model\ProductReviews;
use Nebula\Seo\RichSnippets\Model\Schema\ProductBuilder;
use Nebula\Seo\RichSnippets\Model\Schema\ProductLinks;
use Nebula\Seo\RichSnippets\Model\Schema\ProductImages;
use PHPUnit\Framework\TestCase;

/**
 * ProductGroup for configurables, isRelatedTo for grouped and bundle (#8). A file of its own so it does not
 * collide with ProductBuilderTest from the other open feature branches.
 */
class ProductBuilderVariantsTest extends TestCase
{
    private const URL = 'https://example.test/plaat.html';

    public function testConfigurableIsAProductGroupWithVariants(): void
    {
        $node = $this->builder(variants: [
            'attributes' => [['code' => 'dikte', 'label' => 'Dikte'], ['code' => 'kwaliteit', 'label' => 'Kwaliteit']],
            'products' => [
                $this->product(11, 'PL-18', 'Plaat 18 mm', ['dikte' => '18 mm', 'kwaliteit' => 'A']),
                $this->product(12, 'PL-22', 'Plaat 22 mm', ['dikte' => '22 mm', 'kwaliteit' => 'B'], 'pl22.jpg'),
            ],
        ], prices: [11 => 40.0, 12 => 45.0])->build();

        self::assertSame('ProductGroup', $node['@type']);
        self::assertSame('PL', $node['productGroupID']);
        self::assertSame(['https://schema.org/size'], $node['variesBy']);
        self::assertArrayNotHasKey('offers', $node);
        self::assertCount(2, $node['hasVariant']);

        [$first, $second] = $node['hasVariant'];
        self::assertSame(self::URL . '#variant-PL-18', $first['@id']);
        self::assertSame('Plaat 18 mm', $first['name']);
        self::assertSame(self::URL, $first['url']);
        self::assertSame('18 mm', $first['size']);
        self::assertSame(
            [['@type' => 'PropertyValue', 'name' => 'Kwaliteit', 'value' => 'A']],
            $first['additionalProperty']
        );
        self::assertSame('40.00', $first['offers']['price']);
        self::assertSame(self::URL, $first['offers']['url']);
        self::assertSame('https://media.test/catalog/product/parent.jpg', $first['image']);
        self::assertSame('https://media.test/catalog/product/pl22.jpg', $second['image']);
        self::assertSame('45.00', $second['offers']['price']);
    }

    public function testMixedVariantsKeepOnlyThePricedOnes(): void
    {
        $node = $this->builder(variants: [
            'attributes' => [],
            'products' => [
                $this->product(11, 'PL-18', 'Plaat 18 mm'),
                $this->product(12, 'PL-22', 'Plaat 22 mm'),
                $this->product(13, 'PL-25', 'Plaat 25 mm'),
            ],
        ], prices: [12 => 45.0])->build();

        self::assertSame('ProductGroup', $node['@type']);
        self::assertSame(['PL-22'], array_column($node['hasVariant'], 'sku'));
        foreach ($node['hasVariant'] as $variant) {
            self::assertArrayHasKey('offers', $variant, 'a variant without an Offer is not a valid Product');
        }
    }

    public function testNoPricedVariantGivesAPlainProductWithTheParentsReviews(): void
    {
        $rating = ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 2];
        $review = [['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => 'Jan']]];
        $reviews = $this->createMock(ProductReviews::class);
        $reviews->expects(self::once())->method('build')
            ->with(self::callback(static fn (Product $product): bool => $product->getSku() === 'PL'))
            ->willReturn(['aggregateRating' => $rating, 'review' => $review]);

        // auto mode with guest prices hidden (Commerce365 hide_prices_guest), as on De Gouw
        $node = $this->builder(variants: [
            'attributes' => [['code' => 'dikte', 'label' => 'Dikte']],
            'products' => [
                $this->product(11, 'PL-18', 'Plaat 18 mm', ['dikte' => '18 mm']),
                $this->product(12, 'PL-22', 'Plaat 22 mm', ['dikte' => '22 mm']),
            ],
        ], prices: [11 => 40.0, 12 => 45.0], offerMode: Config::OFFER_MODE_AUTO, reviews: $reviews)->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame(self::URL . '#product', $node['@id']);
        self::assertSame('PL', $node['sku']);
        self::assertSame('https://media.test/catalog/product/parent.jpg', $node['image']);
        self::assertSame($rating, $node['aggregateRating']);
        self::assertSame($review, $node['review']);
        self::assertArrayNotHasKey('offers', $node);
        self::assertArrayNotHasKey('hasVariant', $node);
        self::assertArrayNotHasKey('productGroupID', $node);
        self::assertArrayNotHasKey('variesBy', $node);
    }

    public function testProductGroupCarriesTheParentsOwnReviews(): void
    {
        $rating = ['@type' => 'AggregateRating', 'ratingValue' => 4.0, 'reviewCount' => 1];
        $review = [['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => 'Jan']]];
        $reviews = $this->createMock(ProductReviews::class);
        $reviews->expects(self::once())->method('build')
            ->with(self::callback(static fn (Product $product): bool => $product->getSku() === 'PL'))
            ->willReturn(['aggregateRating' => $rating, 'review' => $review]);

        $node = $this->builder(variants: [
            'attributes' => [],
            'products' => [$this->product(11, 'PL-18', 'Plaat 18 mm')],
        ], prices: [11 => 40.0], reviews: $reviews)->build();

        self::assertSame('ProductGroup', $node['@type']);
        self::assertSame($rating, $node['aggregateRating']);
        self::assertSame($review, $node['review']);
        self::assertArrayNotHasKey('aggregateRating', $node['hasVariant'][0]);
        self::assertArrayNotHasKey('review', $node['hasVariant'][0]);
    }

    public function testProductGroupWithoutReviewsHasNoRating(): void
    {
        $node = $this->builder(variants: [
            'attributes' => [],
            'products' => [$this->product(11, 'PL-18', 'Plaat 18 mm')],
        ], prices: [11 => 40.0])->build();

        self::assertSame('ProductGroup', $node['@type']);
        self::assertArrayNotHasKey('aggregateRating', $node);
        self::assertArrayNotHasKey('review', $node);
    }

    public function testOfferModeNeverWithReviewsGivesAPlainProduct(): void
    {
        $node = $this->builder(variants: [
            'attributes' => [],
            'products' => [$this->product(11, 'PL-18', 'Plaat 18 mm')],
        ], prices: [11 => 40.0], offerMode: Config::OFFER_MODE_NEVER, reviews: $this->reviewed())->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame(4.5, $node['aggregateRating']['ratingValue']);
        self::assertArrayNotHasKey('hasVariant', $node);
        self::assertArrayNotHasKey('offers', $node);
    }

    public function testConfigurableWithoutPricedVariantOrReviewsPrintsNoProduct(): void
    {
        // auto mode with guest prices hidden and no reviews: 1028-TRICOYA-244 on De Gouw (#41)
        $node = $this->builder(variants: [
            'attributes' => [['code' => 'dikte', 'label' => 'Dikte']],
            'products' => [
                $this->product(11, 'PL-18', 'Plaat 18 mm', ['dikte' => '18 mm']),
                $this->product(12, 'PL-22', 'Plaat 22 mm', ['dikte' => '22 mm']),
            ],
        ], prices: [11 => 40.0, 12 => 45.0], offerMode: Config::OFFER_MODE_AUTO)->build();

        self::assertNull($node);
    }

    public function testOfferModeNeverWithoutReviewsPrintsNoProduct(): void
    {
        $node = $this->builder(variants: [
            'attributes' => [],
            'products' => [$this->product(11, 'PL-18', 'Plaat 18 mm')],
        ], prices: [11 => 40.0], offerMode: Config::OFFER_MODE_NEVER)->build();

        self::assertNull($node);
    }

    public function testSimpleWithOnlyAnOfferIsAProduct(): void
    {
        $node = $this->builder()->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame('12.50', $node['offers']['price']);
        self::assertArrayNotHasKey('aggregateRating', $node);
        self::assertArrayNotHasKey('review', $node);
    }

    public function testSimpleWithOnlyReviewsIsAProduct(): void
    {
        $node = $this->builder(offerMode: Config::OFFER_MODE_AUTO, reviews: $this->reviewed())->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame(4.5, $node['aggregateRating']['ratingValue']);
        self::assertCount(1, $node['review']);
        self::assertArrayNotHasKey('offers', $node);
    }

    public function testSimpleWithoutOfferOrReviewsPrintsNoProduct(): void
    {
        self::assertNull($this->builder(offerMode: Config::OFFER_MODE_AUTO)->build());
        self::assertNull($this->builder(offerMode: Config::OFFER_MODE_NEVER)->build());
    }

    public function testGroupedWithoutOfferOrReviewsPrintsNoProduct(): void
    {
        $node = $this->builder(
            items: [$this->product(21, 'LAT-1', 'Lat 1', visible: true)],
            prices: [21 => 3.5],
            offerMode: Config::OFFER_MODE_NEVER
        )->build();

        self::assertNull($node, 'the isRelatedTo list goes with the Product node');
    }

    public function testConfigurableWithoutVariantsStaysAProduct(): void
    {
        $node = $this->builder(variants: ['attributes' => [], 'products' => []])->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame('12.50', $node['offers']['price']);
    }

    public function testVariantsSwitchedOff(): void
    {
        $node = $this->builder(
            variants: ['attributes' => [], 'products' => [$this->product(11, 'PL-18', 'Plaat 18 mm')]],
            items: [$this->product(21, 'LAT', 'Lat')],
            enabled: false
        )->build();

        self::assertSame('Product', $node['@type']);
        self::assertArrayNotHasKey('hasVariant', $node);
        self::assertArrayNotHasKey('isRelatedTo', $node);
    }

    public function testGroupedItemsAreRelatedProducts(): void
    {
        $node = $this->builder(
            items: [
                $this->product(21, 'LAT-1', 'Lat 1', visible: true),
                $this->product(22, 'LAT-2', 'Lat 2'),
            ],
            prices: [22 => 3.5]
        )->build();

        self::assertSame('Product', $node['@type']);
        self::assertSame('12.50', $node['offers']['price']);
        self::assertSame([
            ['@type' => 'Product', 'name' => 'Lat 1', 'sku' => 'LAT-1', 'url' => 'https://example.test/lat-1.html'],
            [
                '@type' => 'Product',
                'name' => 'Lat 2',
                'sku' => 'LAT-2',
                'url' => self::URL,
                'offers' => $node['isRelatedTo'][1]['offers'],
            ],
        ], $node['isRelatedTo']);
        self::assertSame('3.50', $node['isRelatedTo'][1]['offers']['price']);
    }

    /**
     * @param array{attributes: list<array{code: string, label: string}>, products: list<Product>}|null $variants
     * @param list<Product> $items
     * @param array<int, float> $prices variant and item guest prices
     */
    private function builder(
        ?array $variants = null,
        array $items = [],
        array $prices = [],
        string $offerMode = Config::OFFER_MODE_ALWAYS,
        bool $enabled = true,
        ?ProductReviews $reviews = null
    ): ProductBuilder {
        $config = $this->createStub(Config::class);
        $config->method('isProductEnabled')->willReturn(true);
        $config->method('getOfferMode')->willReturn($offerMode);
        $config->method('getPriceValidDays')->willReturn(365);
        $config->method('getCondition')->willReturn('NewCondition');
        $config->method('showAvailability')->willReturn(false);
        $config->method('showVariants')->willReturn($enabled);
        $config->method('getVariesBy')->willReturn(['dikte' => 'size', 'color' => 'color']);

        $parent = $this->product(7, 'PL', 'Plaat', [], 'parent.jpg');
        $catalogHelper = $this->createStub(CatalogHelper::class);
        $catalogHelper->method('getProduct')->willReturn($parent);

        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $store->method('getBaseCurrencyCode')->willReturn('EUR');
        $store->method('getBaseUrl')->willReturn('https://media.test/');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $guestPrice = $this->createStub(GuestPrice::class);
        $guestPrice->method('get')->willReturn(12.5);
        $guestPrice->method('getMany')->willReturnCallback(
            static fn (array $ids): array => array_intersect_key($prices, array_flip($ids))
        );
        $displayPrice = $this->createStub(DisplayPrice::class);
        $displayPrice->method('amount')->willReturnCallback(static fn (Product $product, float $price): float => $price);
        $displayPrice->method('currency')->willReturn('EUR');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-10-27'));

        $relations = $this->createStub(ProductRelations::class);
        $relations->method('variants')->willReturn($variants);
        $relations->method('items')->willReturn($items);

        return $this->newBuilder(
            config: $config,
            catalogHelper: $catalogHelper,
            storeManager: $storeManager,
            images: new ProductImages($storeManager),
            guestPrice: $guestPrice,
            displayPrice: $displayPrice,
            timezone: $timezone,
            relations: $relations,
            reviews: $reviews
        );
    }

    /** Reviews that hand back one rating and one review for any product. */
    private function reviewed(): ProductReviews
    {
        $reviews = $this->createStub(ProductReviews::class);
        $reviews->method('build')->willReturn([
            'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 1],
            'review' => [['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => 'Jan']]],
        ]);

        return $reviews;
    }

    /**
     * @param array<string, string> $options select attribute code => option label
     */
    private function product(
        int $id,
        string $sku,
        string $name,
        array $options = [],
        string $image = '',
        bool $visible = false
    ): Product {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturnCallback(function (string $code) use ($options) {
            if (!isset($options[$code])) {
                return false;
            }
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getFrontendInput')->willReturn('select');

            return $attribute;
        });

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getSku')->willReturn($sku);
        $product->method('getName')->willReturn($name);
        $product->method('getImage')->willReturn($image);
        $product->method('getProductUrl')->willReturn(
            $id === 7 ? self::URL : 'https://example.test/' . strtolower($sku) . '.html'
        );
        $product->method('isVisibleInSiteVisibility')->willReturn($visible);
        $product->method('getResource')->willReturn($resource);
        $product->method('getAttributeText')->willReturnCallback(static fn (string $code) => $options[$code] ?? false);

        return $product;
    }

    /**
     * Named arguments for what the test controls; every other constructor dependency (added by later
     * features) is stubbed, so a new ProductBuilder argument does not touch this test.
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
