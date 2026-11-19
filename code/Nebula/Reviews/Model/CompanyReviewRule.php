<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Nebula\Reviews\Model\ResourceModel\CompanyMembers;
use Nebula\Reviews\Model\ResourceModel\ReviewedProducts;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;

/**
 * One review per B2B company and product, in any status. Shared by the storefront form (for a clear
 * message) and the save backstop. The exception is client aware, so GraphQL shows its message too.
 */
class CompanyReviewRule
{
    /**
     * @param CompanyMembers $companyMembers
     * @param ReviewedProducts $reviewedProducts
     * @param ReviewMeta $reviewMeta
     */
    public function __construct(
        private readonly CompanyMembers $companyMembers,
        private readonly ReviewedProducts $reviewedProducts,
        private readonly ReviewMeta $reviewMeta
    ) {
    }

    /**
     * @param int $customerId
     * @param int $productId the parent, for a variant
     * @return array{id: int, name: string|null}|null the author's company, or null for a consumer
     * @throws GraphQlInputException when the company already reviewed the product
     */
    public function companyFor(int $customerId, int $productId): ?array
    {
        $companyId = $this->companyMembers->companyOf($customerId);
        if ($companyId === null) {
            return null;
        }
        $companyName = $this->companyMembers->companyName($companyId);
        if ($this->alreadyReviewed($companyId, $productId)) {
            throw new GraphQlInputException(__(
                '%1 already reviewed this product. Each company can leave one review per product.',
                $companyName ?? __('Your company')
            ));
        }

        return ['id' => $companyId, 'name' => $companyName];
    }

    /**
     * Stored company first, then current members: reviews from before this rule carry no company.
     *
     * @param int $companyId
     * @param int $productId
     * @return bool
     */
    private function alreadyReviewed(int $companyId, int $productId): bool
    {
        return $this->reviewMeta->companyReviewed($companyId, $productId)
            || $this->reviewedProducts->find($this->companyMembers->memberIds($companyId), [$productId]) !== [];
    }
}
