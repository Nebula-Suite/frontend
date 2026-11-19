<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Locations and their store view links. The links are written with the row (`store_ids`) and read
 * back into it on load.
 */
class Location extends AbstractDb
{
    public const TABLE = 'nebula_richsnippets_location';
    public const STORE_TABLE = 'nebula_richsnippets_location_store';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'location_id');
    }

    /**
     * The active locations for a store view (linked to it or to all store views), in sort order, as
     * raw rows. Cleaning is LocationData::read()'s job.
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveRows(int $storeId): array
    {
        $connection = $this->getConnection();
        $linked = $connection->select()
            ->from($this->getTable(self::STORE_TABLE), ['location_id'])
            ->where('store_id IN (?)', array_values(array_unique([0, $storeId])));
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('is_active = ?', 1)
            ->where('location_id IN (?)', $linked)
            ->order(['sort_order ASC', 'name ASC', 'location_id ASC']);

        return array_values($connection->fetchAll($select));
    }

    /**
     * @return list<int>
     */
    public function getStoreIds(int $locationId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(self::STORE_TABLE), ['store_id'])
            ->where('location_id = ?', $locationId)
            ->order('store_id ASC');

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * @param AbstractModel $object
     * @return $this
     */
    protected function _afterLoad(AbstractModel $object)
    {
        if ($object->getId()) {
            $object->setData('store_ids', $this->getStoreIds((int) $object->getId()));
        }

        return parent::_afterLoad($object);
    }

    /**
     * @param AbstractModel $object
     * @return $this
     */
    protected function _afterSave(AbstractModel $object)
    {
        $storeIds = $object->getData('store_ids');
        if (is_array($storeIds)) {
            $locationId = (int) $object->getId();
            $storeIds = array_values(array_unique(array_map('intval', $storeIds)));
            $connection = $this->getConnection();
            $table = $this->getTable(self::STORE_TABLE);
            $connection->delete($table, ['location_id = ?' => $locationId]);
            if ($storeIds !== []) {
                $connection->insertMultiple($table, array_map(
                    static fn (int $storeId): array => ['location_id' => $locationId, 'store_id' => $storeId],
                    $storeIds
                ));
            }
        }

        return parent::_afterSave($object);
    }
}
