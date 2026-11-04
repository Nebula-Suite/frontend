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

/**
 * Saves the public shop reply that the admin review form posts as `shop_reply`. Registered in the
 * adminhtml area only. A save without the field (a mass status update) leaves the reply untouched.
 */
class SaveShopReply implements ObserverInterface
{
    public function __construct(
        private readonly ReviewMeta $reviewMeta
    ) {
    }

    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$review->getId() || !$review->hasData('shop_reply')) {
            return;
        }
        $this->reviewMeta->saveReply((int) $review->getId(), (string) $review->getData('shop_reply'));
    }
}
