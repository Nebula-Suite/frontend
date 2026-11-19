<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Magento\Review\Model\Review;
use Nebula\Reviews\Api\ProductReviewsInterface;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;

/**
 * Approved reviews from Magento's own tables, with the verified flag and the author's company from
 * `nebula_review`. The author is the nickname, or "Name at Company" for a B2B company member.
 */
class ProductReviews implements ProductReviewsInterface
{
    public function __construct(
        private readonly CollectionFactory $reviewCollectionFactory,
        private readonly ReviewMeta $reviewMeta,
        private readonly AuthorName $authorName
    ) {
    }

    /**
     * @return list<array{author: string, date: string, title: string, body: string, rating: float|null, verified: bool}>
     */
    public function getApproved(int $productId, int $storeId, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }
        $collection = $this->reviewCollectionFactory->create()
            ->addStoreFilter($storeId)
            ->addStatusFilter(Review::STATUS_APPROVED)
            ->addEntityFilter(Review::ENTITY_PRODUCT_CODE, $productId)
            ->setDateOrder()
            ->setPageSize($limit)
            ->setCurPage(1);
        $collection->load();
        $collection->addRateVotes();

        $ids = [];
        foreach ($collection as $review) {
            $ids[] = (int) $review->getId();
        }
        $meta = $this->reviewMeta->getByReviewIds($ids);

        $reviews = [];
        foreach ($collection as $review) {
            $id = (int) $review->getId();
            $percents = [];
            foreach ($review->getRatingVotes() ?? [] as $vote) {
                $percents[] = (float) $vote->getPercent();
            }
            $percents = array_filter($percents, static fn (float $percent): bool => $percent > 0);
            $reviews[] = [
                'author' => $this->authorName->format(
                    (string) $review->getData('nickname'),
                    $meta[$id]['company_name'] ?? null
                ),
                'date' => substr((string) $review->getData('created_at'), 0, 10),
                'title' => (string) $review->getData('title'),
                'body' => (string) $review->getData('detail'),
                'rating' => $percents === []
                    ? null
                    : round(max(1.0, min(5.0, array_sum($percents) / count($percents) / 20)), 1),
                'verified' => $meta[$id]['is_verified'] ?? false,
            ];
        }

        return $reviews;
    }
}
