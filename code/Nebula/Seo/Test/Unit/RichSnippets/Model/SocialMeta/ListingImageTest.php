<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\SocialMeta;

use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\View\LayoutInterface;
use Nebula\Seo\RichSnippets\Model\SocialMeta\ListingImage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The first listed product that has a picture of its own supplies the category's og:image.
 */
class ListingImageTest extends TestCase
{
    private function product(mixed $image): Product
    {
        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $product->setData(['image' => $image]);

        return $product;
    }

    public function testTakesTheFirstProductInListingOrder(): void
    {
        $first = $this->product('/a/b.jpg');

        self::assertSame($first, ListingImage::firstWithImage([$first, $this->product('/c/d.jpg')]));
    }

    public function testSkipsProductsWithoutAPicture(): void
    {
        $withImage = $this->product('/c/d.jpg');
        $list = [$this->product(null), $this->product('no_selection'), $this->product(' '), $withImage];

        self::assertSame($withImage, ListingImage::firstWithImage($list));
    }

    public function testNoProductWithAPictureIsNoImage(): void
    {
        self::assertNull(ListingImage::firstWithImage([$this->product('no_selection')]));
        self::assertNull(ListingImage::firstWithImage([]));
    }

    /**
     * @param array<int, Product> $items
     * @return array{0: ListingImage, 1: MockObject&Collection, 2: MockObject&Toolbar}
     */
    private function listing(array $items, ?LoggerInterface $logger = null, bool $loaded = false, ?\Throwable $failure = null): array
    {
        $collection = $this->getMockBuilder(Collection::class)->disableOriginalConstructor()
            ->onlyMethods(['isLoaded', 'getIterator', 'setCurPage', 'setPageSize', 'removeAttributeToSelect', 'addAttributeToSelect'])
            ->getMock();
        $collection->method('isLoaded')->willReturn($loaded);
        if ($failure !== null) {
            $collection->method('getIterator')->willThrowException($failure);
        } else {
            $collection->method('getIterator')->willReturn(new \ArrayIterator($items));
        }
        $toolbar = $this->getMockBuilder(Toolbar::class)->disableOriginalConstructor()
            ->onlyMethods(['setCollection'])->getMock();
        $block = $this->getMockBuilder(ListProduct::class)->disableOriginalConstructor()
            ->onlyMethods(['getLoadedProductCollection', 'getToolbarBlock'])->getMock();
        $block->method('getLoadedProductCollection')->willReturn($collection);
        $block->method('getToolbarBlock')->willReturn($toolbar);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturn($block);
        $image = $this->createStub(ImageHelper::class);
        $image->method('init')->willReturnSelf();
        $image->method('getUrl')->willReturnCallback(static fn () => 'https://shop.test/media/img.jpg');

        return [new ListingImage($layout, $image, $logger ?? $this->createStub(LoggerInterface::class)), $collection, $toolbar];
    }

    public function testTheCopyIsCutToPageOneAndTheImageAttribute(): void
    {
        [$listing, $collection, $toolbar] = $this->listing([$this->product('/a/b.jpg')]);
        $order = [];
        $toolbar->expects(self::once())->method('setCollection')
            ->willReturnCallback(static function () use (&$order, $toolbar) {
                $order[] = 'toolbar';

                return $toolbar;
            });
        $collection->expects(self::once())->method('setCurPage')->with(1)
            ->willReturnCallback(static function () use (&$order, $collection) {
                $order[] = 'page';

                return $collection;
            });
        $collection->expects(self::once())->method('setPageSize')->with(5)->willReturnSelf();
        $collection->expects(self::once())->method('removeAttributeToSelect')->willReturnSelf();
        $collection->expects(self::once())->method('addAttributeToSelect')->with('image')->willReturnSelf();

        self::assertSame('https://shop.test/media/img.jpg', $listing->url());
        self::assertSame(['toolbar', 'page'], $order, 'the toolbar sorts first, the cut comes after it');
    }

    public function testALoadedCollectionIsUsedAsIs(): void
    {
        [$listing, $collection, $toolbar] = $this->listing([$this->product('/a/b.jpg')], null, true);
        $toolbar->expects(self::never())->method('setCollection');
        $collection->expects(self::never())->method('setPageSize');

        self::assertSame('https://shop.test/media/img.jpg', $listing->url());
    }

    public function testNoListBlockIsNoImage(): void
    {
        $layout = $this->createStub(LayoutInterface::class);
        $listing = new ListingImage($layout, $this->createStub(ImageHelper::class), $this->createStub(LoggerInterface::class));

        self::assertSame('', $listing->url());
    }

    public function testAFailingLoadIsLoggedAndGivesNoImage(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        [$listing] = $this->listing([], $logger, false, new \RuntimeException('search down'));

        self::assertSame('', $listing->url());
    }
}
