<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Reviews;

use Magento\Framework\App\ResourceConnection;
use Magento\Review\Model\Review;

/**
 * Counts the approved product reviews that carry no star vote.
 *
 * Magento only writes a vote for a rating the review form showed, so a shop without an active rating
 * for the store view collects reviews that never reach the Product snippet.
 */
class UnratedReviewCount
{
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param int $storeId 0 counts the reviews of every store view
     * @return int
     */
    public function get(int $storeId): int
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['review' => $this->resource->getTableName('review')], [])
            ->join(
                ['entity' => $this->resource->getTableName('review_entity')],
                'entity.entity_id = review.entity_id',
                []
            )
            ->join(
                ['store' => $this->resource->getTableName('review_store')],
                'store.review_id = review.review_id',
                []
            )
            ->joinLeft(
                ['vote' => $this->resource->getTableName('rating_option_vote')],
                'vote.review_id = review.review_id',
                []
            )
            ->columns(['total' => 'COUNT(DISTINCT review.review_id)'])
            ->where('entity.entity_code = ?', Review::ENTITY_PRODUCT_CODE)
            ->where('review.status_id = ?', Review::STATUS_APPROVED)
            ->where('store.store_id = ?', $storeId)
            ->where('vote.vote_id IS NULL');

        return (int) $connection->fetchOne($select);
    }
}
