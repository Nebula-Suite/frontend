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
 * Stores the company CompanyRule put on a new review, once. Later saves of the review carry no
 * company and leave the stored name alone.
 */
class SaveCompany implements ObserverInterface
{
    /**
     * @param ReviewMeta $reviewMeta
     */
    public function __construct(
        private readonly ReviewMeta $reviewMeta
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$review->getId()) {
            return;
        }
        $companyId = (int) $review->getData(CompanyRule::COMPANY_ID);
        $companyName = trim((string) $review->getData(CompanyRule::COMPANY_NAME));
        if ($companyId < 1 || $companyName === '') {
            return;
        }
        $this->reviewMeta->saveCompany((int) $review->getId(), $companyId, $companyName);
    }
}
