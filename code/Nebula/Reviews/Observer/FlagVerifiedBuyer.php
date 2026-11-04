<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\Model\VerifiedBuyer;

/**
 * After a product review by a customer is saved, records whether that customer bought the product.
 * Re-checked on every save, so a review left before the order completed turns verified when an admin
 * saves it again.
 */
class FlagVerifiedBuyer implements ObserverInterface
{
    public function __construct(
        private readonly VerifiedBuyer $verifiedBuyer,
        private readonly ReviewMeta $reviewMeta
    ) {
    }

    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$review->getId()) {
            return;
        }
        $customerId = (int) $review->getCustomerId();
        if ($customerId < 1) {
            return;
        }
        $orderId = $this->verifiedBuyer->findOrderId($customerId, (int) $review->getEntityPkValue());
        $this->reviewMeta->saveVerified((int) $review->getId(), $orderId);
    }
}
