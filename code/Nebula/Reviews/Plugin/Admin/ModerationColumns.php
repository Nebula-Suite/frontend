<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin\Admin;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Review\Model\ResourceModel\Review\Product\Collection;

/**
 * Gives the Nebula Admin review grid its verified, rating and company columns. The stock collection only filters
 * on a fixed list of fields, so the joined columns need a filter of their own here. The grid calls
 * addStoreData() on every load, which makes it the one public seam to join from.
 */
class ModerationColumns
{
    private const META_ALIAS = 'nr';
    private const RATING_ALIAS = 'nrv';

    /** Grid filter_index to the SQL expression it filters on. */
    private const FILTERS = [
        'nr.is_verified' => 'IFNULL(nr.is_verified, 0)',
        'nrv.stars' => 'nrv.stars',
        'nr.company_name' => 'nr.company_name',
    ];

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param Collection $subject
     * @param Collection $result
     * @return Collection
     */
    public function afterAddStoreData(Collection $subject, Collection $result): Collection
    {
        $select = $subject->getSelect();
        if (isset($select->getPart(Select::FROM)[self::META_ALIAS])) {
            return $result;
        }

        $connection = $subject->getConnection();
        $votes = $connection->select()
            ->from($this->resource->getTableName('rating_option_vote'), [
                'review_id',
                'stars' => new \Zend_Db_Expr('ROUND(AVG(percent) / 20)'),
            ])
            ->group('review_id');

        $select->joinLeft(
            [self::META_ALIAS => $this->resource->getTableName('nebula_review')],
            'nr.review_id = rt.review_id',
            [
                'is_verified' => new \Zend_Db_Expr('IFNULL(nr.is_verified, 0)'),
                'company_name' => 'nr.company_name',
            ]
        )->joinLeft(
            [self::RATING_ALIAS => $votes],
            'nrv.review_id = rt.review_id',
            ['rating_stars' => 'nrv.stars']
        );

        return $result;
    }

    /**
     * @param Collection $subject
     * @param callable $proceed
     * @param mixed $attribute
     * @param mixed $condition
     * @param string $joinType
     * @return Collection
     */
    public function aroundAddAttributeToFilter(
        Collection $subject,
        callable $proceed,
        $attribute,
        $condition = null,
        $joinType = 'inner'
    ): Collection {
        if (!is_string($attribute) || !isset(self::FILTERS[$attribute])) {
            return $proceed($attribute, $condition, $joinType);
        }

        $subject->getSelect()->where(
            $subject->getConnection()->prepareSqlCondition(self::FILTERS[$attribute], $condition)
        );

        return $subject;
    }
}
