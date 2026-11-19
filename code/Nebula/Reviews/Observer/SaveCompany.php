<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;

/**
 * Stores the company CompanyRule put on a new review, once. Later saves of the review carry no
 * company and leave the stored name alone. The company id is stored even when the company has no
 * name. A second review of the product by the same company, from a parallel request that passed the
 * check, fails on the unique key and is refused here, which rolls the review save back.
 */
class SaveCompany implements ObserverInterface
{
    /**
     * @param ReviewMeta $reviewMeta
     * @param CompanyReviewRule $rule
     */
    public function __construct(
        private readonly ReviewMeta $reviewMeta,
        private readonly CompanyReviewRule $rule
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
        $productId = (int) $review->getEntityPkValue();
        if ($companyId < 1 || $productId < 1) {
            return;
        }
        $companyName = trim((string) $review->getData(CompanyRule::COMPANY_NAME));
        try {
            $this->reviewMeta->saveCompany((int) $review->getId(), $companyId, $companyName ?: null, $productId);
        } catch (DuplicateException) {
            throw $this->rule->racedRefusal($companyName ?: null);
        }
    }
}
