<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin;

use Magento\Review\Model\Rating;
use Nebula\Reviews\Model\ParentProduct;

/**
 * A review's star votes go to the same product as the review. Both the storefront form and the admin
 * pass the product the review was written for, which for a variant is not where Observer\ParentRule
 * put the review; the parent's rating summary would then miss the vote.
 */
class VoteOnParent
{
    public function __construct(
        private readonly ParentProduct $parentProduct
    ) {
    }

    /**
     * @param Rating $subject
     * @param int|string $optionId
     * @param int|string $entityPkValue
     * @return array{0: int|string, 1: int|string}
     */
    public function beforeAddOptionVote(Rating $subject, $optionId, $entityPkValue): array
    {
        if ((int) $subject->getReviewId() < 1 || (int) $entityPkValue < 1) {
            return [$optionId, $entityPkValue];
        }

        return [$optionId, $this->parentProduct->resolve((int) $entityPkValue)];
    }
}
