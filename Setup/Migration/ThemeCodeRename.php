<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Setup\Migration;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Carries an install from the theme codes Nebula/Nft and Nebula/NftChild onto Nebula/Storefront
 * and Nebula/StorefrontChild (nebula-frontend#175).
 *
 * Magento registers a renamed theme as a new row and leaves the old one behind, so every scope
 * that selected the old row keeps pointing at a theme with no files. This moves each selection
 * and each child theme over to the new row, then removes the old row. It needs the new row to
 * exist, so it runs from the recurring data script, after Magento_Theme has registered themes.
 * Rows that cascade-delete with the old theme (widgets, their placements, theme files) are moved
 * first, and so are theme ids stored as plain values (page, category and product custom design).
 * A second run finds nothing to move.
 */
class ThemeCodeRename
{
    private const THEME_ID_PATH = 'design/theme/theme_id';

    private const CACHE_BY_ID = 'theme-by-id-';

    private const CACHE_BY_PATH = 'theme';

    /**
     * @param ResourceConnection $resource
     * @param CacheInterface $cache
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Move every old frontend theme row that has a registered replacement.
     *
     * @return int Number of old theme rows removed.
     */
    public function migrate(): int
    {
        $removed = 0;
        foreach (LegacyNames::THEME_CODES as $old => $new) {
            $oldId = $this->themeId($old);
            $newId = $this->themeId($new);
            if ($oldId === null || $newId === null) {
                continue;
            }
            $this->repoint($oldId, $newId);
            $this->copyPreview($oldId, $newId);
            $this->deleteRow($oldId, $old);
            $this->cache->remove(self::CACHE_BY_ID . $newId);
            $this->cache->remove(self::CACHE_BY_PATH . 'frontend/' . $new);
            $removed++;
        }

        return $removed;
    }

    /**
     * Point every scope's selected theme, the child themes and the design grid at the new row.
     *
     * @param int $oldId
     * @param int $newId
     * @return void
     */
    private function repoint(int $oldId, int $newId): void
    {
        $connection = $this->connection();
        $connection->update(
            $this->resource->getTableName('core_config_data'),
            ['value' => (string) $newId],
            ['path = ?' => self::THEME_ID_PATH, 'value = ?' => (string) $oldId]
        );
        $connection->update(
            $this->resource->getTableName('theme'),
            ['parent_id' => $newId],
            ['parent_id = ?' => $oldId]
        );
        $this->repointForeignKeys($oldId, $newId);
        $this->repointPlainValues($oldId, $newId);
        $grid = $this->resource->getTableName('design_config_grid_flat');
        if ($connection->isTableExists($grid) && $connection->tableColumnExists($grid, 'theme_theme_id')) {
            $connection->update($grid, ['theme_theme_id' => $newId], ['theme_theme_id = ?' => $oldId]);
        }
    }

    /**
     * Move every row that references the old theme by foreign key, so the cascade delete spares it.
     *
     * Found through the schema, so a table added by another module is covered too.
     *
     * @param int $oldId
     * @param int $newId
     * @return void
     */
    private function repointForeignKeys(int $oldId, int $newId): void
    {
        $connection = $this->connection();
        $theme = $this->resource->getTableName('theme');
        $references = $connection->fetchAll(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?'
            . ' AND REFERENCED_COLUMN_NAME = ? AND TABLE_NAME <> ?',
            [$theme, 'theme_id', $theme]
        );
        foreach ($references as $reference) {
            $connection->update(
                $reference['TABLE_NAME'],
                [$reference['COLUMN_NAME'] => $newId],
                [$reference['COLUMN_NAME'] . ' = ?' => $oldId]
            );
        }
    }

    /**
     * Move theme ids kept as plain values: page custom theme, scheduled design changes and the
     * custom design attribute of categories and products.
     *
     * @param int $oldId
     * @param int $newId
     * @return void
     */
    private function repointPlainValues(int $oldId, int $newId): void
    {
        $connection = $this->connection();
        $plain = [
            ['cms_page', 'custom_theme'],
            ['design_change', 'design'],
        ];
        foreach ($plain as [$table, $column]) {
            $table = $this->resource->getTableName($table);
            if ($connection->isTableExists($table) && $connection->tableColumnExists($table, $column)) {
                $connection->update($table, [$column => (string) $newId], [$column . ' = ?' => (string) $oldId]);
            }
        }
        foreach (['catalog_category_entity', 'catalog_product_entity'] as $entity) {
            foreach (['int', 'varchar'] as $type) {
                $this->repointDesignAttribute($entity . '_' . $type, $oldId, $newId);
            }
        }
    }

    /**
     * @param string $valueTable For example catalog_product_entity_int.
     * @param int $oldId
     * @param int $newId
     * @return void
     */
    private function repointDesignAttribute(string $valueTable, int $oldId, int $newId): void
    {
        $connection = $this->connection();
        $table = $this->resource->getTableName($valueTable);
        if (!$connection->isTableExists($table)) {
            return;
        }
        $attributes = $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('eav_attribute'), 'attribute_id')
                ->where('attribute_code = ?', 'custom_design')
                ->where('backend_type = ?', substr($valueTable, strrpos($valueTable, '_') + 1))
        );
        if ($attributes) {
            $connection->update(
                $table,
                ['value' => (string) $newId],
                ['attribute_id IN (?)' => $attributes, 'value = ?' => (string) $oldId]
            );
        }
    }

    /**
     * Give the new row the old row's preview image when it has none.
     *
     * @param int $oldId
     * @param int $newId
     * @return void
     */
    private function copyPreview(int $oldId, int $newId): void
    {
        $connection = $this->connection();
        $table = $this->resource->getTableName('theme');
        $preview = $connection->fetchOne(
            $connection->select()->from($table, 'preview_image')->where('theme_id = ?', $oldId)
        );
        if ($preview) {
            $connection->update(
                $table,
                ['preview_image' => $preview],
                ['theme_id = ?' => $newId, "COALESCE(preview_image, '') = ?" => '']
            );
        }
    }

    /**
     * @param int $oldId
     * @param string $oldCode
     * @return void
     */
    private function deleteRow(int $oldId, string $oldCode): void
    {
        $this->connection()->delete($this->resource->getTableName('theme'), ['theme_id = ?' => $oldId]);
        $this->cache->remove(self::CACHE_BY_ID . $oldId);
        $this->cache->remove(self::CACHE_BY_PATH . 'frontend/' . $oldCode);
    }

    /**
     * @param string $themePath For example Nebula/Storefront.
     * @return int|null
     */
    private function themeId(string $themePath): ?int
    {
        $connection = $this->connection();
        $id = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('theme'), 'theme_id')
                ->where('theme_path = ?', $themePath)
                ->where('area = ?', 'frontend')
        );

        return $id ? (int) $id : null;
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }
}
