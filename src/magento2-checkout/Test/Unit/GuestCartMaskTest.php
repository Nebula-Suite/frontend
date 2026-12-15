<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\QuoteIdMask;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Nebula\Checkout\Model\Checkout\GuestCartMask;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The guest cart id the guest REST routes take. An empty cart has no saved quote, and a mask row
 * for quote 0 breaks the foreign key to the quote table, so it must never be written.
 */
class GuestCartMaskTest extends TestCase
{
    public function testAQuoteWithoutAnIdGetsNoMaskAndNothingIsWritten(): void
    {
        $lookup = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $lookup->expects($this->never())->method('execute');
        $factory = $this->createMock(QuoteIdMaskFactory::class);
        $factory->expects($this->never())->method('create');
        $resource = $this->createMock(QuoteIdMaskResource::class);
        $resource->expects($this->never())->method('save');

        $this->assertNull((new GuestCartMask($lookup, $factory, $resource))->get(0));
    }

    public function testAnExistingMaskIsReturnedWithoutWritingAnother(): void
    {
        $lookup = $this->createStub(QuoteIdToMaskedQuoteIdInterface::class);
        $lookup->method('execute')->with(7)->willReturn('abc123');
        $factory = $this->createMock(QuoteIdMaskFactory::class);
        $factory->expects($this->never())->method('create');
        $resource = $this->createMock(QuoteIdMaskResource::class);
        $resource->expects($this->never())->method('save');

        $this->assertSame('abc123', (new GuestCartMask($lookup, $factory, $resource))->get(7));
    }

    public function testAQuoteWithoutAMaskGetsOneSaved(): void
    {
        $lookup = $this->createStub(QuoteIdToMaskedQuoteIdInterface::class);
        $lookup->method('execute')->willThrowException(new NoSuchEntityException());
        $mask = (new \ReflectionClass(QuoteIdMask::class))->newInstanceWithoutConstructor();
        $mask->setMaskedId('fresh456');
        $factory = $this->createStub(QuoteIdMaskFactory::class);
        $factory->method('create')->willReturn($mask);
        $resource = $this->createMock(QuoteIdMaskResource::class);
        $resource->expects($this->once())->method('save')->with($mask);

        $this->assertSame('fresh456', (new GuestCartMask($lookup, $factory, $resource))->get(7));
        $this->assertSame(7, $mask->getQuoteId());
    }
}
