<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\Order;
use Nebula\Reviews\Model\ParentProduct;
use Nebula\Reviews\Model\VerifiedBuyer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VerifiedBuyerTest extends TestCase
{
    /** @var array<string, mixed> where clause => bound value */
    private array $where = [];

    private string|false $found = false;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function orderStates(): array
    {
        return [
            'processing' => [Order::STATE_PROCESSING, true],
            'complete' => [Order::STATE_COMPLETE, true],
            'new' => [Order::STATE_NEW, false],
            'pending payment' => [Order::STATE_PENDING_PAYMENT, false],
            'payment review' => [Order::STATE_PAYMENT_REVIEW, false],
            'on hold' => [Order::STATE_HOLDED, false],
            'canceled' => [Order::STATE_CANCELED, false],
            'closed' => [Order::STATE_CLOSED, false],
        ];
    }

    #[DataProvider('orderStates')]
    public function testOnlyProcessingAndCompleteOrdersCount(string $state, bool $counts): void
    {
        $this->buyer()->findOrderId(5, 7);

        self::assertSame($counts, in_array($state, $this->where['o.state IN (?)'], true));
    }

    public function testLooksUpTheProductAndItsVariantsForTheCustomer(): void
    {
        $this->buyer()->findOrderId(5, 7);

        self::assertSame(5, $this->where['o.customer_id = ?']);
        self::assertSame([7, 71, 72], $this->where['i.product_id IN (?)']);
    }

    public function testReturnsTheOrderIdWhenFound(): void
    {
        $this->found = '120';

        self::assertSame(120, $this->buyer()->findOrderId(5, 7));
    }

    public function testReturnsNullWhenTheCustomerNeverBoughtIt(): void
    {
        self::assertNull($this->buyer()->findOrderId(5, 7));
    }

    public function testGuestIsNeverVerifiedAndNotQueried(): void
    {
        self::assertNull($this->buyer()->findOrderId(0, 7));
        self::assertSame([], $this->where);
    }

    private function buyer(): VerifiedBuyer
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'join', 'order', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('where')->willReturnCallback(function (string $cond, mixed $value) use ($select) {
            $this->where[$cond] = $value;

            return $select;
        });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnCallback(fn () => $this->found);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->with('sales')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $parent = $this->createMock(ParentProduct::class);
        $parent->method('withChildren')->willReturn([7, 71, 72]);

        return new VerifiedBuyer($resource, $parent);
    }
}
