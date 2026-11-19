<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Reviews;

use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Magento\Review\Model\ResourceModel\Review\Summary\CollectionFactory as SummaryCollectionFactory;
use Magento\Review\Model\Review;
use Nebula\Seo\RichSnippets\Api\ReviewSourceInterface;

/**
 * Magento's own product reviews: approved ones only, for this store view.
 *
 * The summary is Magento's aggregate (review_entity_summary), which counts approved reviews and
 * averages their votes as a percentage; 20% is one star. Approving or editing a review cleans the
 * product's cache tag, so the cached product page picks up the change.
 */
class NativeReviewSource implements ReviewSourceInterface
{
    public function __construct(
        private readonly CollectionFactory $reviewCollectionFactory,
        private readonly SummaryCollectionFactory $summaryCollectionFactory
    ) {
    }

    public function getSummary(int $productId, int $storeId): ?array
    {
        $summary = $this->summaryCollectionFactory->create()
            ->addEntityFilter($productId)
            ->addStoreFilter($storeId)
            ->getFirstItem();
        $count = (int) $summary->getData('reviews_count');
        $percent = (float) $summary->getData('rating_summary');
        if ($count < 1 || $percent <= 0) {
            return null;
        }

        return ['rating' => self::stars($percent), 'count' => $count];
    }

    public function getReviews(int $productId, int $storeId, int $limit): array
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

        $reviews = [];
        foreach ($collection as $review) {
            $percents = [];
            foreach ($review->getRatingVotes() ?? [] as $vote) {
                $percents[] = (float) $vote->getPercent();
            }
            $percents = array_filter($percents, static fn (float $percent): bool => $percent > 0);
            $reviews[] = [
                'author' => (string) $review->getData('nickname'),
                'date' => substr((string) $review->getData('created_at'), 0, 10),
                'title' => (string) $review->getData('title'),
                'body' => (string) $review->getData('detail'),
                'rating' => $percents === [] ? null : self::stars(array_sum($percents) / count($percents)),
            ];
        }

        return $reviews;
    }

    /**
     * A Magento rating percentage as stars from 1 to 5, one decimal.
     */
    private static function stars(float $percent): float
    {
        return round(max(1.0, min(5.0, $percent / 20)), 1);
    }
}
