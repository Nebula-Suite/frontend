<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\SuccessOrders;
use PHPUnit\Framework\TestCase;

class SuccessOrdersTest extends TestCase
{
    private function successOrders(array $orders = []): SuccessOrders
    {
        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn($orders);
        $repository = $this->createStub(OrderRepositoryInterface::class);
        $repository->method('getList')->willReturn($result);

        $builder = $this->createStub(SearchCriteriaBuilder::class);
        $builder->method('addFilter')->willReturnSelf();
        $builder->method('create')->willReturn($this->createStub(SearchCriteria::class));

        $store = $this->createStub(Store::class);
        $store->method('getFrontendName')->willReturn('Demo shop');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new SuccessOrders($repository, $builder, $storeManager);
    }

    public function testNothingWithoutOrderIds(): void
    {
        $subject = $this->successOrders();
        self::assertNull($subject->getTrackingData());

        $subject->setOrderIds('not a list');
        self::assertNull($subject->getTrackingData());

        $subject->setOrderIds([0, '']);
        self::assertNull($subject->getTrackingData());
    }

    public function testShapesTheOrderLikeMagentoGoogleGtag(): void
    {
        $item = $this->createStub(Item::class);
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getName')->willReturn('Widget');
        $item->method('getPrice')->willReturn('9.994');
        $item->method('getQtyOrdered')->willReturn('2.0');

        $order = $this->createStub(Order::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getIncrementId')->willReturn('000000123');
        $order->method('getGrandTotal')->willReturn('21.456');
        $order->method('getTaxAmount')->willReturn('3.1');
        $order->method('getShippingAmount')->willReturn('5');
        $order->method('getOrderCurrencyCode')->willReturn('EUR');

        $subject = $this->successOrders([$order]);
        $subject->setOrderIds(['12']);

        self::assertSame(
            [
                'orders' => [[
                    'transaction_id' => '000000123',
                    'value' => 21.46,
                    'tax' => 3.1,
                    'shipping' => 5.0,
                    'currency' => 'EUR',
                ]],
                'products' => [[
                    'item_id' => 'SKU-1',
                    'item_name' => 'Widget',
                    'affiliation' => 'Demo shop',
                    'price' => 9.99,
                    'quantity' => 2,
                ]],
            ],
            $subject->getTrackingData()
        );
    }
}
