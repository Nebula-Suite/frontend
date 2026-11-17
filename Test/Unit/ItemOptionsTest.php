<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Catalog\Helper\Product\Configuration\ConfigurationInterface;
use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Catalog\Model\Product;
use Magento\Quote\Model\Quote\Item;
use Nebula\Checkout\ViewModel\ItemOptions;
use PHPUnit\Framework\TestCase;

/**
 * The chosen options a checkout summary line lists: whatever core's configuration helper for the
 * item's type returns (the same source as the cart section), as plain text.
 *
 * The shapes below are the ones the cart section carried on a real cart: plain values, a file
 * option whose value is a download link beside a plain print_value, and downloadable links as an
 * array with an escaped apostrophe.
 */
final class ItemOptionsTest extends TestCase
{
    public function testTheTypesOwnHelperIsAskedAndItsOptionsBecomeText(): void
    {
        $helper = $this->createMock(ConfigurationInterface::class);
        $helper->expects($this->once())->method('getOptions')->willReturn([
            ['label' => 'Size', 'value' => 'M'],
            ['label' => 'Artwork', 'value' => '<a href="/dl">art.png</a> 1 x 1 px.', 'print_value' => 'art.png 1 x 1 px.'],
            ['label' => 'Downloads', 'value' => ['Beginner&#039;s Yoga', 'Bonus']],
            ['label' => 'Note', 'value' => "<b>Gift</b>\n  wrapped"],
        ]);
        $pool = $this->createMock(ConfigurationPool::class);
        $pool->expects($this->once())->method('getByProductType')->with('downloadable')->willReturn($helper);

        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('downloadable');
        $item = $this->createStub(Item::class);
        $item->method('getProduct')->willReturn($product);

        $this->assertSame([
            ['label' => 'Size', 'value' => 'M'],
            ['label' => 'Artwork', 'value' => 'art.png 1 x 1 px.'],
            ['label' => 'Downloads', 'value' => "Beginner's Yoga, Bonus"],
            ['label' => 'Note', 'value' => 'Gift wrapped'],
        ], (new ItemOptions($pool))->lines($item));
    }

    /**
     * Core formats a typed text option escaped in value and keeps it raw in print_value; a select
     * title arrives escaped in both. Each comes back as the literal text, neither dropped as a tag
     * nor kept as markup, and the template escapes it again on the way out.
     */
    public function testATypedValueThatLooksLikeMarkupStaysLiteralText(): void
    {
        $helper = $this->createStub(ConfigurationInterface::class);
        $helper->method('getOptions')->willReturn([
            ['label' => 'Engraving', 'value' => '&lt;img src=x onerror=alert(1)&gt;', 'print_value' => '<img src=x onerror=alert(1)>'],
            ['label' => 'Size', 'value' => 'S &amp; M', 'print_value' => 'S &amp; M'],
        ]);
        $pool = $this->createStub(ConfigurationPool::class);
        $pool->method('getByProductType')->willReturn($helper);

        $this->assertSame([
            ['label' => 'Engraving', 'value' => '<img src=x onerror=alert(1)>'],
            ['label' => 'Size', 'value' => 'S & M'],
        ], (new ItemOptions($pool))->lines($this->itemOf('simple')));
    }

    public function testAnItemWithoutOptionsListsNothing(): void
    {
        $helper = $this->createStub(ConfigurationInterface::class);
        $helper->method('getOptions')->willReturn([]);
        $pool = $this->createStub(ConfigurationPool::class);
        $pool->method('getByProductType')->willReturn($helper);

        $this->assertSame([], (new ItemOptions($pool))->lines($this->itemOf('simple')));
    }

    private function itemOf(string $type): Item
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $item = $this->createStub(Item::class);
        $item->method('getProduct')->willReturn($product);

        return $item;
    }
}
