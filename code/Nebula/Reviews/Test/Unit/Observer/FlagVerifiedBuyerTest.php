<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\Model\VerifiedBuyer;
use Nebula\Reviews\Observer\FlagVerifiedBuyer;
use PHPUnit\Framework\TestCase;

class FlagVerifiedBuyerTest extends TestCase
{
    public function testCustomerReviewStoresTheOrderThatVerifiedIt(): void
    {
        $buyer = $this->createMock(VerifiedBuyer::class);
        $buyer->expects(self::once())->method('findOrderId')->with(5, 7)->willReturn(120);
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveVerified')->with(12, 120);

        (new FlagVerifiedBuyer($buyer, $meta))->execute($this->event(12, 5, 7));
    }

    public function testNoQualifyingOrderStoresUnverified(): void
    {
        $buyer = $this->createMock(VerifiedBuyer::class);
        $buyer->method('findOrderId')->willReturn(null);
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveVerified')->with(12, null);

        (new FlagVerifiedBuyer($buyer, $meta))->execute($this->event(12, 5, 7));
    }

    public function testGuestReviewWritesNothing(): void
    {
        $buyer = $this->createMock(VerifiedBuyer::class);
        $buyer->expects(self::never())->method('findOrderId');
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('saveVerified');

        (new FlagVerifiedBuyer($buyer, $meta))->execute($this->event(12, 0, 7));
    }

    private function event(int $reviewId, int $customerId, int $productId): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setData(['review_id' => $reviewId, 'customer_id' => $customerId, 'entity_pk_value' => $productId]);
        $review->setIdFieldName('review_id');

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
