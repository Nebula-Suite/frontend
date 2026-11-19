<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\TransportInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Nebula\Reviews\Model\Request\Config;
use Nebula\Reviews\Model\Request\OptOutLink;
use Nebula\Reviews\Model\Request\OrderSkip;
use Nebula\Reviews\Model\Request\Processor;
use Nebula\Reviews\Model\Request\ProductPicker;
use Nebula\Reviews\Model\Request\Recipients;
use Nebula\Reviews\Model\ResourceModel\CompanyMembers;
use Nebula\Reviews\Model\ResourceModel\OptOut;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;
use Nebula\Reviews\Model\ResourceModel\ReviewedProducts;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ProcessorTest extends TestCase
{
    private const ROW = ['request_id' => 3, 'order_id' => 40, 'store_id' => 1];

    private bool $maySend = true;

    private ?int $companyId = null;

    /** @var list<int> */
    private array $reviewed = [];

    /** @var list<int>|null customer ids passed to the reviewed lookup */
    private ?array $reviewers = null;

    /** @var list<string> */
    private array $mailedTo = [];

    /** @var array{string, string|null}|null */
    private ?array $marked = null;

    public function testNoEmailWithoutTheConsentSetting(): void
    {
        $this->maySend = false;

        self::assertSame(RequestQueue::SKIPPED, $this->processor()->process(self::ROW));
        self::assertSame([RequestQueue::SKIPPED, Processor::SKIP_CONSENT], $this->marked);
        self::assertSame([], $this->mailedTo);
    }

    public function testConsumerGetsOneEmailForTheProductsNotYetReviewed(): void
    {
        $this->reviewed = [9];

        self::assertSame(RequestQueue::SENT, $this->processor()->process(self::ROW));
        self::assertSame([5], $this->reviewers);
        self::assertSame(['bo@example.com'], $this->mailedTo);
    }

    public function testSkipsWhenEveryProductWasReviewed(): void
    {
        $this->reviewed = [7, 9];

        self::assertSame(RequestQueue::SKIPPED, $this->processor()->process(self::ROW));
        self::assertSame([RequestQueue::SKIPPED, Processor::SKIP_REVIEWED], $this->marked);
    }

    public function testB2bChecksEveryoneAtTheCompanyAndMailsTheAdminToo(): void
    {
        $this->companyId = 2;

        self::assertSame(RequestQueue::SENT, $this->processor()->process(self::ROW));
        self::assertSame([5, 6, 8], $this->reviewers);
        self::assertSame(['bo@example.com', 'ada@example.com'], $this->mailedTo);
    }

    private function processor(): Processor
    {
        $config = $this->createMock(Config::class);
        $config->method('maySend')->willReturnCallback(fn (): bool => $this->maySend);
        $config->method('template')->willReturn('nebula_reviews_request_template');
        $config->method('identity')->willReturn('general');

        $queue = $this->createMock(RequestQueue::class);
        $queue->method('mark')->willReturnCallback(function (int $id, string $status, ?string $reason): void {
            $this->marked = [$status, $reason];
        });

        $order = $this->createMock(Order::class);
        $order->method('getState')->willReturn(Order::STATE_COMPLETE);
        $order->method('getCustomerId')->willReturn(5);
        $order->method('getCustomerEmail')->willReturn('bo@example.com');
        $order->method('getCustomerFirstname')->willReturn('Bo');
        $order->method('getCustomerLastname')->willReturn('Buyer');
        $orders = $this->createMock(OrderRepositoryInterface::class);
        $orders->method('get')->willReturn($order);

        $picker = $this->createMock(ProductPicker::class);
        $picker->method('pick')->willReturn([7, 9]);

        $members = $this->createMock(CompanyMembers::class);
        $members->method('companyOf')->willReturnCallback(fn (): ?int => $this->companyId);
        $members->method('memberIds')->willReturn([5, 6, 8]);
        $members->method('admins')->willReturn(['ada@example.com' => 'Ada Admin']);

        $reviewed = $this->createMock(ReviewedProducts::class);
        $reviewed->method('find')->willReturnCallback(function (array $customers): array {
            $this->reviewers = $customers;

            return $this->reviewed;
        });

        $optOut = $this->createMock(OptOut::class);
        $optOut->method('filterOptedOut')->willReturn([]);

        $product = $this->createMock(Product::class);
        $product->method('getStatus')->willReturn(1);
        $product->method('isVisibleInSiteVisibility')->willReturn(true);
        $product->method('getName')->willReturn('Lamp');
        $product->method('getProductUrl')->willReturn('https://shop.test/lamp.html');
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($product);

        return new Processor(
            $config,
            $queue,
            $orders,
            new OrderSkip(),
            $picker,
            $members,
            $reviewed,
            $optOut,
            new Recipients(),
            $products,
            $this->createMock(OptOutLink::class),
            $this->transportBuilder(),
            $this->createMock(LoggerInterface::class)
        );
    }

    private function transportBuilder(): TransportBuilder&MockObject
    {
        $builder = $this->createMock(TransportBuilder::class);
        foreach (['setTemplateIdentifier', 'setTemplateOptions', 'setTemplateVars', 'setFromByScope'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('addTo')->willReturnCallback(function (string $email) use ($builder): TransportBuilder {
            $this->mailedTo[] = $email;

            return $builder;
        });
        $builder->method('getTransport')->willReturn($this->createMock(TransportInterface::class));

        return $builder;
    }
}
