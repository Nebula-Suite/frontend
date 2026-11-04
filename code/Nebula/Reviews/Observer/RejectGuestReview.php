<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Review\Model\Review;

/**
 * The server side backstop for login required: refuses to save a review without a customer, before
 * it is written. Registered for the frontend and graphql areas only, so admin edits, imports and
 * cron keep working. A storefront save path that skips Magento's own guest check (a third-party
 * controller, a config override) still cannot store a guest review.
 */
class RejectGuestReview implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || (int) $review->getCustomerId() > 0) {
            return;
        }

        throw new LocalizedException(__('Please sign in to write a review.'));
    }
}
