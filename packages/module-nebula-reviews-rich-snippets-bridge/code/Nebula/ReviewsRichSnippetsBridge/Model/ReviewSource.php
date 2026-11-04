<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\ReviewsRichSnippetsBridge\Model;

use Nebula\Reviews\Api\ProductReviewsInterface;
use Nebula\RichSnippets\Api\ReviewSourceInterface;
use Nebula\RichSnippets\Model\Reviews\NativeReviewSource;

/**
 * Rich Snippets' review seam, answered by Nebula Reviews: the review list and the author display
 * name (the nickname now, "Name at Company" from phase 3) come from Nebula Reviews.
 * The summary stays Magento's own aggregate. Rich Snippets' review shape has no verified field
 * (Schema.org Review has none either), so the flag is not passed on.
 */
class ReviewSource implements ReviewSourceInterface
{
    public function __construct(
        private readonly NativeReviewSource $native,
        private readonly ProductReviewsInterface $productReviews
    ) {
    }

    public function getSummary(int $productId, int $storeId): ?array
    {
        return $this->native->getSummary($productId, $storeId);
    }

    /**
     * @return list<array{author: string, date: string, title: string, body: string, rating: float|null}>
     */
    public function getReviews(int $productId, int $storeId, int $limit): array
    {
        $reviews = [];
        foreach ($this->productReviews->getApproved($productId, $storeId, $limit) as $review) {
            $reviews[] = [
                'author' => $review['author'],
                'date' => $review['date'],
                'title' => $review['title'],
                'body' => $review['body'],
                'rating' => $review['rating'],
            ];
        }

        return $reviews;
    }
}
