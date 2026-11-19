<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Review\Model\Review;

/**
 * Which of a set of products any of a set of customers already reviewed, in any status: a pending
 * or rejected review still means the customer was heard.
 */
class ReviewedProducts
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param list<int> $customerIds
     * @param list<int> $productIds
     * @return list<int> the reviewed product ids
     */
    public function find(array $customerIds, array $productIds): array
    {
        if ($customerIds === [] || $productIds === []) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->distinct()
            ->from(['r' => $this->resource->getTableName('review')], ['entity_pk_value'])
            ->join(['d' => $this->resource->getTableName('review_detail')], 'd.review_id = r.review_id', [])
            ->join(['e' => $this->resource->getTableName('review_entity')], 'e.entity_id = r.entity_id', [])
            ->where('e.entity_code = ?', Review::ENTITY_PRODUCT_CODE)
            ->where('d.customer_id IN (?)', $customerIds)
            ->where('r.entity_pk_value IN (?)', $productIds);

        return array_map('intval', $connection->fetchCol($select));
    }
}
