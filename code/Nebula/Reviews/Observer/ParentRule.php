<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ParentProduct;

/**
 * Stores a review written on a variant on its configurable parent, before it is saved. Product
 * reviews only; category and customer reviews are left alone.
 */
class ParentRule implements ObserverInterface
{
    public function __construct(
        private readonly ParentProduct $parentProduct
    ) {
    }

    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$this->isProductReview($review)) {
            return;
        }
        $productId = (int) $review->getEntityPkValue();
        if ($productId < 1) {
            return;
        }
        $parentId = $this->parentProduct->resolve($productId);
        if ($parentId !== $productId) {
            $review->setEntityPkValue($parentId);
        }
    }

    private function isProductReview(Review $review): bool
    {
        $entityId = (int) $review->getEntityId();

        return $entityId === 0 || $entityId === (int) $review->getEntityIdByCode(Review::ENTITY_PRODUCT_CODE);
    }
}
