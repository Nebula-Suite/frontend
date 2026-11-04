<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ParentProduct;
use Nebula\Reviews\Observer\ParentRule;
use PHPUnit\Framework\TestCase;

class ParentRuleTest extends TestCase
{
    public function testVariantReviewMovesToParent(): void
    {
        $review = $this->review(0, 42);

        $this->observer([42 => 7])->execute($this->event($review));

        self::assertSame(7, $review->getData('entity_pk_value'));
    }

    public function testSimpleWithoutParentIsLeftAlone(): void
    {
        $review = $this->review(1, 9);

        $this->observer([])->execute($this->event($review));

        self::assertSame(9, $review->getData('entity_pk_value'));
    }

    public function testNonProductReviewIsLeftAlone(): void
    {
        $review = $this->review(3, 42);

        $this->observer([42 => 7])->execute($this->event($review));

        self::assertSame(42, $review->getData('entity_pk_value'));
    }

    /**
     * @param array<int, int> $parents
     */
    private function observer(array $parents): ParentRule
    {
        $parentProduct = $this->createMock(ParentProduct::class);
        $parentProduct->method('resolve')->willReturnCallback(
            static fn (int $id): int => $parents[$id] ?? $id
        );

        return new ParentRule($parentProduct);
    }

    private function review(int $entityId, int $productId): Review
    {
        $review = $this->getMockBuilder(Review::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityIdByCode'])
            ->getMock();
        $review->method('getEntityIdByCode')->willReturn(1);
        $review->setData(['entity_id' => $entityId, 'entity_pk_value' => $productId]);

        return $review;
    }

    private function event(Review $review): Observer
    {
        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
