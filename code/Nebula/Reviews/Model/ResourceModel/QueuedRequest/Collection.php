<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel\QueuedRequest;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\Reviews\Model\QueuedRequest;
use Nebula\Reviews\Model\ResourceModel\QueuedRequest as QueuedRequestResource;

/**
 * Feeds the admin queue grid (view/adminhtml/grid/nebula_reviews_request_listing.json), with the
 * order number joined in.
 */
class Collection extends AbstractCollection
{
    /** @var string */
    protected $_idFieldName = 'request_id';

    /**
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(QueuedRequest::class, QueuedRequestResource::class);
        $this->_map['fields'] = [
            'request_id' => 'main_table.request_id',
            'store_id' => 'main_table.store_id',
            'status' => 'main_table.status',
            'created_at' => 'main_table.created_at',
            'increment_id' => 'so.increment_id',
        ];
    }

    /**
     * @return $this
     */
    protected function _initSelect()
    {
        parent::_initSelect();
        $this->getSelect()->joinLeft(
            ['so' => $this->getTable('sales_order')],
            'so.entity_id = main_table.order_id',
            ['increment_id']
        );

        return $this;
    }
}
