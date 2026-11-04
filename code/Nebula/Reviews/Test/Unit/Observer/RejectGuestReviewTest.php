<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Review\Model\Review;
use Nebula\Reviews\Observer\RejectGuestReview;
use PHPUnit\Framework\TestCase;

class RejectGuestReviewTest extends TestCase
{
    public function testGuestReviewIsRefusedBeforeSave(): void
    {
        $this->expectException(LocalizedException::class);

        (new RejectGuestReview())->execute($this->event(null));
    }

    public function testCustomerReviewIsSaved(): void
    {
        $this->expectNotToPerformAssertions();

        (new RejectGuestReview())->execute($this->event(5));
    }

    private function event(?int $customerId): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setData('customer_id', $customerId);

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
