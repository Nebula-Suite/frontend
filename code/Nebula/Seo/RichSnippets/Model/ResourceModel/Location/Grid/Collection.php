<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\ResourceModel\Location\Grid;

use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location\Collection as LocationCollection;

/**
 * The admin grid's rows: each location with its store views as one `stores` text. The links are
 * grouped in a subquery, so there is still one row per location for paging and counting.
 */
class Collection extends LocationCollection
{
    /** Location columns, qualified for filters and sorting because the joined tables share names. */
    private const COLUMNS = [
        'location_id', 'is_active', 'name', 'business_type', 'street', 'postcode', 'city', 'region',
        'country_id', 'telephone', 'email', 'latitude', 'longitude', 'sort_order', 'created_at', 'updated_at',
    ];

    /**
     * @return $this
     */
    protected function _initSelect()
    {
        parent::_initSelect();

        $connection = $this->getConnection();
        $stores = $connection->select()
            ->from(
                ['link' => $this->getTable(LocationResource::STORE_TABLE)],
                [
                    'location_id',
                    'store_ids' => new \Zend_Db_Expr("GROUP_CONCAT(link.store_id ORDER BY link.store_id SEPARATOR ',')"),
                    'store_names' => new \Zend_Db_Expr("GROUP_CONCAT(store.name ORDER BY link.store_id SEPARATOR ', ')"),
                ]
            )
            ->joinLeft(
                ['store' => $this->getTable('store')],
                'store.store_id = link.store_id AND link.store_id > 0',
                []
            )
            ->group('link.location_id');
        $this->getSelect()->joinLeft(
            ['stores' => $stores],
            'stores.location_id = main_table.location_id',
            ['store_ids', 'store_names']
        );

        foreach (self::COLUMNS as $column) {
            $this->addFilterToMap($column, 'main_table.' . $column);
        }

        return $this;
    }

    /**
     * @return $this
     */
    protected function _afterLoad()
    {
        foreach ($this->getItems() as $item) {
            $ids = explode(',', (string) $item->getData('store_ids'));
            $item->setData(
                'stores',
                in_array('0', $ids, true) ? (string) __('All Store Views') : (string) $item->getData('store_names')
            );
        }

        return parent::_afterLoad();
    }

    /**
     * @param string $field
     * @param string $direction
     * @return $this
     */
    public function setOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        return parent::setOrder($this->_getMappedField($field), $direction);
    }

    /**
     * @param string $field
     * @param string $direction
     * @return $this
     */
    public function addOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        return parent::addOrder($this->_getMappedField($field), $direction);
    }
}
