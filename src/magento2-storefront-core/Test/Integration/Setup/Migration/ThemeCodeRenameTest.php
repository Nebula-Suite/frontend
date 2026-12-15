<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Integration\Setup\Migration;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Nebula\StorefrontCore\Setup\Migration\ThemeCodeRename;
use PHPUnit\Framework\TestCase;

/**
 * Runs the theme code rename against a real database seeded the way a pre-rename install looks.
 *
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
class ThemeCodeRenameTest extends TestCase
{
    private ThemeCodeRename $rename;

    private ResourceConnection $resource;

    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->rename = $objectManager->get(ThemeCodeRename::class);
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resource->getConnection();
        $this->connection->delete($this->resource->getTableName('core_config_data'), ['path = ?' => 'design/theme/theme_id']);
        $this->connection->delete($this->resource->getTableName('theme'), [
            'area = ?' => 'frontend',
            'theme_path IN (?)' => ['Nebula/Nft', 'Nebula/NftChild', 'Nebula/Storefront', 'Nebula/StorefrontChild'],
        ]);
    }

    public function testEveryScopeMovesToTheNewRowAndTheOldRowGoes(): void
    {
        $oldId = $this->insertTheme('Nebula/Nft', null, 'old-preview.jpg');
        $newId = $this->insertTheme('Nebula/Storefront', null, null);
        $this->insertTheme('Nebula/NftChild', $oldId, null);
        $this->insertTheme('Nebula/StorefrontChild', $newId, null);
        $other = $this->insertTheme('Acme/Shop', $oldId, null);

        $config = $this->resource->getTableName('core_config_data');
        foreach ([['default', 0], ['websites', 1], ['stores', 1]] as [$scope, $scopeId]) {
            $this->connection->insert($config, [
                'scope' => $scope, 'scope_id' => $scopeId, 'path' => 'design/theme/theme_id', 'value' => (string) $oldId,
            ]);
        }
        $this->connection->insert($config, [
            'scope' => 'stores', 'scope_id' => 2, 'path' => 'design/theme/theme_id', 'value' => (string) $other,
        ]);

        $this->assertSame(2, $this->rename->migrate());

        foreach ([['default', 0], ['websites', 1], ['stores', 1]] as [$scope, $scopeId]) {
            $this->assertSame((string) $newId, $this->themeSetting($scope, $scopeId));
        }
        $this->assertSame((string) $other, $this->themeSetting('stores', 2), 'a merchant theme stays selected');
        $this->assertSame(1, $this->themeCount('Nebula/Storefront'));
        $this->assertSame(0, $this->themeCount('Nebula/Nft'));
        $this->assertSame(0, $this->themeCount('Nebula/NftChild'));
        $this->assertSame((string) $newId, $this->parentOf($other), 'a child theme follows its parent');
        $this->assertSame('old-preview.jpg', $this->connection->fetchOne(
            $this->connection->select()->from($this->resource->getTableName('theme'), 'preview_image')
                ->where('theme_id = ?', $newId)
        ));
    }

    public function testWidgetsAndTheirPlacementsSurviveTheOldRowBeingRemoved(): void
    {
        $oldId = $this->insertTheme('Nebula/Nft', null, null);
        $newId = $this->insertTheme('Nebula/Storefront', null, null);

        $this->connection->insert($this->resource->getTableName('widget_instance'), [
            'instance_type' => 'Magento\\Cms\\Block\\Widget\\Block',
            'theme_id' => $oldId,
            'title' => 'Promo block',
            'store_ids' => '0',
            'widget_parameters' => '{}',
            'sort_order' => 0,
        ]);
        $instanceId = (int) $this->connection->lastInsertId($this->resource->getTableName('widget_instance'));
        $this->connection->insert($this->resource->getTableName('layout_update'), [
            'handle' => 'cms_index_index',
            'xml' => '<referenceContainer name="content"/>',
        ]);
        $updateId = (int) $this->connection->lastInsertId($this->resource->getTableName('layout_update'));
        $this->connection->insert($this->resource->getTableName('layout_link'), [
            'store_id' => 0,
            'theme_id' => $oldId,
            'layout_update_id' => $updateId,
            'is_temporary' => 0,
        ]);
        $this->connection->insert($this->resource->getTableName('theme_file'), [
            'theme_id' => $oldId,
            'file_path' => 'css/custom.css',
            'file_type' => 'css',
            'content' => 'body{}',
            'sort_order' => 0,
            'is_temporary' => 0,
        ]);

        $this->assertSame(1, $this->rename->migrate());

        $this->assertSame((string) $newId, $this->column('widget_instance', 'theme_id', 'instance_id', $instanceId));
        $this->assertSame((string) $newId, $this->column('layout_link', 'theme_id', 'layout_update_id', $updateId));
        $this->assertSame((string) $newId, $this->column('theme_file', 'theme_id', 'file_path', 'css/custom.css'));
    }

    public function testThemeIdsStoredAsPlainValuesFollowTheNewRow(): void
    {
        $oldId = $this->insertTheme('Nebula/Nft', null, null);
        $newId = $this->insertTheme('Nebula/Storefront', null, null);
        $other = $this->insertTheme('Acme/Shop', null, null);

        $page = $this->resource->getTableName('cms_page');
        $this->connection->insert($page, ['title' => 'Old', 'identifier' => 'rename-old', 'custom_theme' => (string) $oldId]);
        $this->connection->insert($page, ['title' => 'Own', 'identifier' => 'rename-own', 'custom_theme' => (string) $other]);
        $design = $this->resource->getTableName('design_change');
        $this->connection->insert($design, ['store_id' => 1, 'design' => (string) $oldId]);

        $this->assertSame(1, $this->rename->migrate());

        $this->assertSame((string) $newId, $this->column('cms_page', 'custom_theme', 'identifier', 'rename-old'));
        $this->assertSame((string) $other, $this->column('cms_page', 'custom_theme', 'identifier', 'rename-own'));
        $this->assertSame((string) $newId, $this->column('design_change', 'design', 'store_id', 1));
    }

    public function testAnOldRowWithoutAReplacementIsLeftAlone(): void
    {
        $oldId = $this->insertTheme('Nebula/Nft', null, null);

        $this->assertSame(0, $this->rename->migrate());
        $this->assertSame(1, $this->themeCount('Nebula/Nft'));
        $this->assertGreaterThan(0, $oldId);
    }

    public function testASecondRunFindsNothingToMove(): void
    {
        $this->insertTheme('Nebula/Nft', null, null);
        $this->insertTheme('Nebula/Storefront', null, null);

        $this->assertSame(1, $this->rename->migrate());
        $this->assertSame(0, $this->rename->migrate());
    }

    /**
     * @param string $path
     * @param int|null $parent
     * @param string|null $preview
     * @return int
     */
    private function insertTheme(string $path, ?int $parent, ?string $preview): int
    {
        $table = $this->resource->getTableName('theme');
        $this->connection->delete($table, ['theme_path = ?' => $path, 'area = ?' => 'frontend']);
        $this->connection->insert($table, [
            'parent_id' => $parent,
            'theme_path' => $path,
            'theme_title' => $path,
            'preview_image' => $preview,
            'is_featured' => 0,
            'area' => 'frontend',
            'type' => 0,
            'code' => $path,
        ]);

        return (int) $this->connection->lastInsertId($table);
    }

    /**
     * @param string $scope
     * @param int $scopeId
     * @return string|false
     */
    private function themeSetting(string $scope, int $scopeId): string|false
    {
        return $this->connection->fetchOne(
            $this->connection->select()->from($this->resource->getTableName('core_config_data'), 'value')
                ->where('scope = ?', $scope)->where('scope_id = ?', $scopeId)
                ->where('path = ?', 'design/theme/theme_id')
        );
    }

    /**
     * @param string $path
     * @return int
     */
    private function themeCount(string $path): int
    {
        return (int) $this->connection->fetchOne(
            $this->connection->select()->from($this->resource->getTableName('theme'), 'COUNT(*)')
                ->where('theme_path = ?', $path)
        );
    }

    /**
     * @param string $table
     * @param string $column
     * @param string $keyColumn
     * @param int|string $key
     * @return string|false
     */
    private function column(string $table, string $column, string $keyColumn, int|string $key): string|false
    {
        return $this->connection->fetchOne(
            $this->connection->select()->from($this->resource->getTableName($table), $column)
                ->where($keyColumn . ' = ?', $key)
        );
    }

    /**
     * @param int $themeId
     * @return string|false
     */
    private function parentOf(int $themeId): string|false
    {
        return $this->connection->fetchOne(
            $this->connection->select()->from($this->resource->getTableName('theme'), 'parent_id')
                ->where('theme_id = ?', $themeId)
        );
    }
}
