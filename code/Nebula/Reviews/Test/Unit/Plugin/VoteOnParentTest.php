<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Plugin;

use Magento\Review\Model\Rating;
use Nebula\Reviews\Model\ParentProduct;
use Nebula\Reviews\Plugin\VoteOnParent;
use PHPUnit\Framework\TestCase;

class VoteOnParentTest extends TestCase
{
    public function testReviewVoteForAVariantGoesToTheParent(): void
    {
        $parentProduct = $this->createMock(ParentProduct::class);
        $parentProduct->expects(self::once())->method('resolve')->with(11)->willReturn(10);

        self::assertSame([4, 10], (new VoteOnParent($parentProduct))->beforeAddOptionVote($this->rating(100), 4, '11'));
    }

    public function testVoteWithoutReviewIsLeftAlone(): void
    {
        $parentProduct = $this->createMock(ParentProduct::class);
        $parentProduct->expects(self::never())->method('resolve');

        self::assertSame([4, '11'], (new VoteOnParent($parentProduct))->beforeAddOptionVote($this->rating(null), 4, '11'));
    }

    private function rating(?int $reviewId): Rating
    {
        $rating = (new \ReflectionClass(Rating::class))->newInstanceWithoutConstructor();
        $rating->setData('review_id', $reviewId);

        return $rating;
    }
}
