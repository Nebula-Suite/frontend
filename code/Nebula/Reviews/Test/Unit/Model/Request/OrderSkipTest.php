<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Nebula\Reviews\Model\Request\OrderSkip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderSkipTest extends TestCase
{
    /**
     * @return array<string, array{string, float, float, int, string|null}>
     */
    public static function orders(): array
    {
        return [
            'complete' => [Order::STATE_COMPLETE, 100.0, 0.0, 5, null],
            'partly refunded' => [Order::STATE_COMPLETE, 100.0, 40.0, 5, null],
            'fully refunded' => [Order::STATE_CLOSED, 100.0, 100.0, 5, OrderSkip::REFUNDED],
            'canceled' => [Order::STATE_CANCELED, 100.0, 0.0, 5, OrderSkip::CANCELED],
            'guest' => [Order::STATE_COMPLETE, 100.0, 0.0, 0, OrderSkip::GUEST],
            'free order' => [Order::STATE_COMPLETE, 0.0, 0.0, 5, null],
        ];
    }

    #[DataProvider('orders')]
    public function testSkipReason(string $state, float $total, float $refunded, int $customerId, ?string $reason): void
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getState')->willReturn($state);
        $order->method('getBaseGrandTotal')->willReturn($total);
        $order->method('getBaseTotalRefunded')->willReturn($refunded);
        $order->method('getCustomerId')->willReturn($customerId ?: null);
        $order->method('getCustomerIsGuest')->willReturn($customerId === 0 ? 1 : 0);

        self::assertSame($reason, (new OrderSkip())->reason($order));
    }
}
