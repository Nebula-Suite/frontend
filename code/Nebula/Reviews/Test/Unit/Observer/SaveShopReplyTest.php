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
use Nebula\Reviews\Observer\SaveShopReply;
use PHPUnit\Framework\TestCase;

class SaveShopReplyTest extends TestCase
{
    public function testReplyFromTheAdminFormIsStored(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveReply')->with(12, 'Thanks');

        (new SaveShopReply($meta))->execute($this->event(['review_id' => 12, 'shop_reply' => 'Thanks']));
    }

    public function testEmptiedReplyIsPassedOnSoItIsCleared(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveReply')->with(12, '');

        (new SaveShopReply($meta))->execute($this->event(['review_id' => 12, 'shop_reply' => null]));
    }

    public function testSaveWithoutTheFieldLeavesTheReplyAlone(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('saveReply');

        (new SaveShopReply($meta))->execute($this->event(['review_id' => 12, 'status_id' => 1]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function event(array $data): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setIdFieldName('review_id');
        $review->setData($data);

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
