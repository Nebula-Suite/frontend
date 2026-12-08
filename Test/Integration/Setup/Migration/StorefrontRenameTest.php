<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Integration\Setup\Migration;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Nebula\StorefrontCore\Setup\Migration\LegacyNames;
use Nebula\StorefrontCore\Setup\Migration\StorefrontRename;
use PHPUnit\Framework\TestCase;

/**
 * Runs the storefront rename against a real database seeded the way a pre-rename install looks.
 *
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
class StorefrontRenameTest extends TestCase
{
    private const SCOPES = [['default', 0], ['websites', 1], ['stores', 1]];

    private StorefrontRename $rename;

    private ResourceConnection $resource;

    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->rename = $objectManager->get(StorefrontRename::class);
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resource->getConnection();
    }

    public function testConfigMovesAtEveryScopeAndTheOldRowsGo(): void
    {
        $table = $this->resource->getTableName('core_config_data');
        foreach (self::SCOPES as [$scope, $scopeId]) {
            $this->connection->insert($table, [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'path' => LegacyNames::CONFIG_SECTION . '/skin/name',
                'value' => "skin-$scope",
            ]);
        }

        $this->assertSame(3, $this->rename->moveConfig());

        foreach (self::SCOPES as [$scope, $scopeId]) {
            $this->assertSame("skin-$scope", $this->configValue('nebula_storefront/skin/name', $scope, $scopeId));
            $this->assertFalse($this->configValue(LegacyNames::CONFIG_SECTION . '/skin/name', $scope, $scopeId));
        }
        $this->assertSame(0, $this->rename->moveConfig());
    }

    public function testAValueAlreadyUnderTheNewPathWins(): void
    {
        $table = $this->resource->getTableName('core_config_data');
        $this->connection->insertMultiple($table, [
            ['scope' => 'stores', 'scope_id' => 1, 'path' => LegacyNames::CONFIG_SECTION . '/skin/name', 'value' => 'old'],
            ['scope' => 'stores', 'scope_id' => 1, 'path' => 'nebula_storefront/skin/name', 'value' => 'new'],
        ]);

        $this->rename->moveConfig();

        $this->assertSame('new', $this->configValue('nebula_storefront/skin/name', 'stores', 1));
        $this->assertFalse($this->configValue(LegacyNames::CONFIG_SECTION . '/skin/name', 'stores', 1));
    }

    public function testUnderscoresInTheOldPrefixAreNotWildcards(): void
    {
        $table = $this->resource->getTableName('core_config_data');
        $this->connection->insert($table, [
            'scope' => 'default', 'scope_id' => 0, 'path' => 'nebulaXnft/skin/name', 'value' => 'other module',
        ]);

        $this->rename->moveConfig();

        $this->assertSame('other module', $this->configValue('nebulaXnft/skin/name', 'default', 0));
    }

    public function testAdminRoleRulesFollowTheRenamedResources(): void
    {
        $roleTable = $this->resource->getTableName('authorization_role');
        $this->connection->insert($roleTable, [
            'parent_id' => 0, 'tree_level' => 1, 'sort_order' => 0, 'role_type' => 'G', 'user_id' => 0,
            'user_type' => '2', 'role_name' => 'storefront rename test',
        ]);
        $roleId = (int) $this->connection->lastInsertId($roleTable);
        $ruleTable = $this->resource->getTableName('authorization_rule');
        foreach (['Nebula_NftCore::config', 'Nebula_NftPro::campaigns', 'Nebula_NftPromotionsCalendar::calendar'] as $id) {
            $this->connection->insert($ruleTable, ['role_id' => $roleId, 'resource_id' => $id, 'permission' => 'allow']);
        }

        $this->rename->renameAclResources();

        $this->assertSame(
            ['Nebula_StorefrontCore::config', 'Nebula_StorefrontPro::campaigns', 'Nebula_StorefrontPromotionsCalendar::calendar'],
            $this->connection->fetchCol(
                $this->connection->select()->from($ruleTable, 'resource_id')
                    ->where('role_id = ?', $roleId)->order('rule_id')
            )
        );
    }

    public function testAnExistingRuleForTheNewResourceWins(): void
    {
        $roleTable = $this->resource->getTableName('authorization_role');
        $this->connection->insert($roleTable, [
            'parent_id' => 0, 'tree_level' => 1, 'sort_order' => 0, 'role_type' => 'G', 'user_id' => 0,
            'user_type' => '2', 'role_name' => 'storefront rename clash test',
        ]);
        $roleId = (int) $this->connection->lastInsertId($roleTable);
        $ruleTable = $this->resource->getTableName('authorization_rule');
        $this->connection->insert($ruleTable, ['role_id' => $roleId, 'resource_id' => 'Nebula_StorefrontCore::config', 'permission' => 'deny']);
        $this->connection->insert($ruleTable, ['role_id' => $roleId, 'resource_id' => 'Nebula_NftCore::config', 'permission' => 'allow']);

        $this->rename->renameAclResources();

        $this->assertSame(
            [['resource_id' => 'Nebula_StorefrontCore::config', 'permission' => 'deny']],
            $this->connection->fetchAll(
                $this->connection->select()->from($ruleTable, ['resource_id', 'permission'])
                    ->where('role_id = ?', $roleId)
            )
        );
    }

    public function testStoredClassNamesAreRewritten(): void
    {
        $eav = $this->resource->getTableName('eav_attribute');
        $this->connection->insert($eav, [
            'entity_type_id' => 3,
            'attribute_code' => 'storefront_rename_probe',
            'backend_type' => 'varchar',
            'frontend_input' => 'select',
            'source_model' => 'Nebula\\NftCore\\Model\\Config\\Source\\BundleLayout',
        ]);
        $attributeId = (int) $this->connection->lastInsertId($eav);
        $block = $this->resource->getTableName('cms_block');
        $this->connection->insert($block, [
            'title' => 'probe',
            'identifier' => 'storefront-rename-probe',
            'content' => '{{widget type="Nebula\\\\NftPro\\\\Block\\\\Widget" template="Nebula_NftPro::w.phtml"}}',
        ]);
        $blockId = (int) $this->connection->lastInsertId($block);

        $this->rename->rewriteStoredNames();

        $this->assertSame(
            'Nebula\\StorefrontCore\\Model\\Config\\Source\\BundleLayout',
            $this->connection->fetchOne(
                $this->connection->select()->from($eav, 'source_model')->where('attribute_id = ?', $attributeId)
            )
        );
        $this->assertSame(
            '{{widget type="Nebula\\\\StorefrontPro\\\\Block\\\\Widget" template="Nebula_StorefrontPro::w.phtml"}}',
            $this->connection->fetchOne(
                $this->connection->select()->from($block, 'content')->where('block_id = ?', $blockId)
            )
        );
    }

    public function testOldSetupModuleRowsAreRemoved(): void
    {
        $table = $this->resource->getTableName('setup_module');
        $this->connection->insertOnDuplicate($table, ['module' => 'Nebula_NftCore', 'schema_version' => '1.0.0', 'data_version' => '1.0.0']);

        $this->rename->removeOldModuleRows();

        $this->assertFalse(
            $this->connection->fetchOne($this->connection->select()->from($table, 'module')->where('module = ?', 'Nebula_NftCore'))
        );
    }

    /**
     * @param string $path
     * @param string $scope
     * @param int $scopeId
     * @return string|false
     */
    private function configValue(string $path, string $scope, int $scopeId): string|false
    {
        return $this->connection->fetchOne(
            $this->connection->select()
                ->from($this->resource->getTableName('core_config_data'), 'value')
                ->where('path = ?', $path)->where('scope = ?', $scope)->where('scope_id = ?', $scopeId)
        );
    }
}
