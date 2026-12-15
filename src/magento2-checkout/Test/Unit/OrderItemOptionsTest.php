<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Downloadable\Model\Link\Purchased;
use Magento\Downloadable\Model\Link\PurchasedFactory;
use Magento\Downloadable\Model\ResourceModel\Link\Purchased as PurchasedResource;
use Magento\Downloadable\Model\ResourceModel\Link\Purchased\Item\Collection as PurchasedItemCollection;
use Magento\Downloadable\Model\ResourceModel\Link\Purchased\Item\CollectionFactory as PurchasedItemCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Nebula\Checkout\ViewModel\OrderItemOptions;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The chosen options a placed order line lists on the success page, read from the order item's
 * product_options. The arrays below are the shapes core stores when an order is placed: variant
 * labels in attributes_info, custom option values formatted as markup (a text value escaped, a file
 * value as a link beside a plain print_value), bundle selections as names with qty and price, and
 * downloadable links as ids whose titles live in the purchased-link tables.
 */
final class OrderItemOptionsTest extends TestCase
{
    public function testAConfigurableWithCustomOptionsListsVariantThenOptions(): void
    {
        $item = $this->item('configurable', [
            'attributes_info' => [
                ['label' => 'Size', 'value' => 'XS', 'option_id' => 145, 'option_value' => '166'],
                ['label' => 'Color', 'value' => 'Blue', 'option_id' => 93, 'option_value' => '50'],
            ],
            'options' => [
                ['label' => 'Artwork', 'value' => '<a href="/dl">art.png</a> 1 x 1 px.', 'print_value' => 'art.png 1 x 1 px.'],
                ['label' => 'Gift note', 'value' => "Happy\n  birthday"],
            ],
            'additional_options' => [['label' => 'Gift wrap', 'value' => 'Yes']],
        ]);

        $this->assertSame([
            ['label' => 'Size', 'value' => 'XS'],
            ['label' => 'Color', 'value' => 'Blue'],
            ['label' => 'Artwork', 'value' => 'art.png 1 x 1 px.'],
            ['label' => 'Gift note', 'value' => 'Happy birthday'],
            ['label' => 'Gift wrap', 'value' => 'Yes'],
        ], $this->viewModel()->lines($item));
    }

    /**
     * Core formats a typed text option escaped in value and keeps it raw in print_value; a select
     * title arrives escaped in both. Each comes back as the literal text, neither dropped as a tag
     * nor kept as markup, and the template escapes it again on the way out.
     */
    public function testATypedValueThatLooksLikeMarkupStaysLiteralText(): void
    {
        $item = $this->item('simple', [
            'options' => [
                ['label' => 'Engraving', 'value' => '&lt;img src=x onerror=alert(1)&gt;', 'print_value' => '<img src=x onerror=alert(1)>'],
                ['label' => 'Size', 'value' => 'S &amp; M', 'print_value' => 'S &amp; M'],
            ],
        ]);

        $this->assertSame([
            ['label' => 'Engraving', 'value' => '<img src=x onerror=alert(1)>'],
            ['label' => 'Size', 'value' => 'S & M'],
        ], $this->viewModel()->lines($item));
    }

    /**
     * A selection's title is a stored name, not markup, so a literal angle bracket survives. Its
     * price is stored as the total for the chosen qty, which is what core's order view prints.
     */
    public function testABundleListsEachChoiceAsQtyNameAndPrice(): void
    {
        $order = $this->createStub(Order::class);
        $order->method('formatPriceTxt')->willReturnCallback(static fn (float $p): string => sprintf('$%.2f', $p));
        $item = $this->item('bundle', [
            'bundle_options' => [
                1 => ['option_id' => 1, 'label' => 'Strap', 'value' => [['title' => 'Leather <XL>', 'qty' => 1, 'price' => 12.5]]],
                2 => ['option_id' => 2, 'label' => 'Extras', 'value' => [
                    ['title' => 'Bag&trade;', 'qty' => 2, 'price' => 10],
                    ['title' => 'Towel', 'qty' => 1.5, 'price' => 3],
                ]],
            ],
        ], $order);

        $this->assertSame([
            ['label' => 'Strap', 'value' => '1 x Leather <XL> $12.50'],
            ['label' => 'Extras', 'value' => '2 x Bag™ $10.00, 1.5 x Towel $3.00'],
        ], $this->viewModel()->lines($item));
    }

    public function testADownloadableListsItsPurchasedLinksUnderTheirSectionTitle(): void
    {
        $item = $this->item('downloadable', ['links' => ['3', '4']]);

        $this->assertSame(
            [['label' => 'Downloads', 'value' => "Beginner's Yoga, Bonus <track>"]],
            $this->viewModel(['Beginner&#039;s Yoga', 'Bonus <track>'], 'Downloads')->lines($item)
        );
    }

    public function testADownloadableWithoutASectionTitleUsesTheStoreDefault(): void
    {
        $item = $this->item('downloadable', ['links' => ['3']]);

        $this->assertSame(
            [['label' => 'Links', 'value' => 'Track 1']],
            $this->viewModel(['Track 1'], '')->lines($item)
        );
    }

    public function testALineWithoutOptionsListsNothing(): void
    {
        $this->assertSame([], $this->viewModel()->lines($this->item('simple', null)));
        $this->assertSame([], $this->viewModel()->lines($this->item('downloadable', [])));
    }

    /**
     * @param list<string> $linkTitles purchased link titles for any downloadable item
     * @param string $sectionTitle the purchased link section title
     */
    private function viewModel(array $linkTitles = [], string $sectionTitle = ''): OrderItemOptions
    {
        $collection = $this->createStub(PurchasedItemCollection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator(
            array_map(static fn (string $t): DataObject => new DataObject(['link_title' => $t]), $linkTitles)
        ));
        $collections = $this->createStub(PurchasedItemCollectionFactory::class);
        $collections->method('create')->willReturn($collection);

        // getLinkSectionTitle() is a magic getter, so it is answered through __call.
        $purchased = $this->createStub(Purchased::class);
        $purchased->method('__call')->willReturn($sectionTitle);
        $purchasedFactory = $this->createStub(PurchasedFactory::class);
        $purchasedFactory->method('create')->willReturn($purchased);

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('Links');

        return new OrderItemOptions($purchasedFactory, $this->createStub(PurchasedResource::class), $collections, $config);
    }

    /** @param array<string, mixed>|null $productOptions */
    private function item(string $type, ?array $productOptions, ?Order $order = null): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getProductType')->willReturn($type);
        $item->method('getProductOptions')->willReturn($productOptions);
        $item->method('getOrder')->willReturn($order);
        $item->method('getId')->willReturn(7);

        return $item;
    }
}
