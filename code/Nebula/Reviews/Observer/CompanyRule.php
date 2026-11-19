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
use Nebula\Reviews\Model\CompanyReviewRule;

/**
 * The save backstop for one review per B2B company and product (CompanyReviewRule): refuses a new
 * product review by a member of a company that already reviewed the product, and otherwise puts the
 * company on the review for SaveCompany to store. Frontend and graphql only, so admin edits and
 * imports are never refused; it runs after ParentRule, so a variant counts as its parent.
 */
class CompanyRule implements ObserverInterface
{
    public const COMPANY_ID = 'nebula_company_id';
    public const COMPANY_NAME = 'nebula_company_name';

    /**
     * @param CompanyReviewRule $rule
     */
    public function __construct(
        private readonly CompanyReviewRule $rule
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     * @throws LocalizedException when the company already reviewed the product
     */
    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || $review->getId() || !$this->isProductReview($review)) {
            return;
        }
        $customerId = (int) $review->getCustomerId();
        $productId = (int) $review->getEntityPkValue();
        if ($customerId < 1 || $productId < 1) {
            return;
        }
        $company = $this->rule->companyFor($customerId, $productId);
        if ($company === null) {
            return;
        }
        $review->setData(self::COMPANY_ID, $company['id']);
        $review->setData(self::COMPANY_NAME, $company['name']);
    }

    /**
     * @param Review $review
     * @return bool
     */
    private function isProductReview(Review $review): bool
    {
        $entityId = (int) $review->getEntityId();

        return $entityId === 0 || $entityId === (int) $review->getEntityIdByCode(Review::ENTITY_PRODUCT_CODE);
    }
}
