<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Api;

/**
 * A product's approved reviews with this module's data: the author display name and the verified
 * buyer flag. Phase 1 prints the nickname as the author; phase 3 turns it into "Name at Company"
 * behind this same interface, so consumers do not change.
 *
 * The seam other modules read, so none of them has to know this module's tables. The rich snippets
 * bridge (packages/module-nebula-reviews-rich-snippets-bridge) feeds it into the Product JSON-LD.
 * Only approved reviews, newest first. Ratings are on a 1 to 5 scale.
 */
interface ProductReviewsInterface
{
    /**
     * The newest approved reviews, at most $limit. `rating` is null for a review without a rating.
     *
     * @return list<array{author: string, date: string, title: string, body: string, rating: float|null, verified: bool}>
     */
    public function getApproved(int $productId, int $storeId, int $limit): array;
}
