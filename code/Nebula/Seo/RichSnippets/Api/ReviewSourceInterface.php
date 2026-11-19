<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Api;

/**
 * A product's approved, published reviews for the Product node's `aggregateRating` and `review`.
 *
 * The seam for other review providers: the default, Model\Reviews\NativeReviewSource, reads Magento's
 * own reviews. A shop or module that shows reviews from elsewhere prefers its own implementation in
 * di.xml. Return only reviews the product page shows to every visitor, never pending or rejected ones:
 * the page is held in the full page cache, and Google wants the markup to match what is on the page.
 * Ratings are on a 1 to 5 scale.
 */
interface ReviewSourceInterface
{
    /**
     * The average over every approved, rated review, or null when there is none.
     *
     * @return array{rating: float, count: int}|null `count` is the number of approved reviews
     */
    public function getSummary(int $productId, int $storeId): ?array;

    /**
     * The newest approved reviews, at most $limit. `rating` is null for a review without a rating.
     *
     * @return list<array{author: string, date: string, title: string, body: string, rating: float|null}>
     */
    public function getReviews(int $productId, int $storeId, int $limit): array;
}
