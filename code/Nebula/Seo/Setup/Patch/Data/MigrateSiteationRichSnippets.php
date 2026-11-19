<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Takes over the settings and admin role rights of Siteation_RichSnippets, the module this one replaces.
 *
 * - `siteation_richsnippets/*` rows in core_config_data are copied to `nebula_richsnippets/*` at the same scope.
 *   A row that already exists under the new path at that scope wins, and the old row is left alone.
 * - Admin roles that were allowed `Siteation_RichSnippets::config` are allowed `Nebula_RichSnippets::config`.
 *
 * On a shop that never had the Siteation module both steps find nothing. The old rows stay readable, so
 * switching back to Siteation_RichSnippets still finds its own settings.
 */
class MigrateSiteationRichSnippets implements DataPatchInterface
{
    public const OLD_SECTION = 'siteation_richsnippets';
    public const NEW_SECTION = 'nebula_richsnippets';
    public const OLD_RESOURCE = 'Siteation_RichSnippets::config';
    public const NEW_RESOURCE = 'Nebula_RichSnippets::config';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();
        $this->copyConfig();
        $this->copyRoleRights();
        $connection->endSetup();

        return $this;
    }

    private function copyConfig(): void
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['scope', 'scope_id', 'path', 'value'])
                ->where('path LIKE ?', self::OLD_SECTION . '/%')
        );
        if ($rows === []) {
            return;
        }
        $data = array_map(
            static fn (array $row): array => [
                $row['scope'],
                (int) $row['scope_id'],
                self::newPath((string) $row['path']),
                $row['value'],
            ],
            $rows
        );
        // The unique key is (scope, scope_id, path), so a row already under the new path is kept.
        $connection->insertArray($table, ['scope', 'scope_id', 'path', 'value'], $data, AdapterInterface::INSERT_IGNORE);
    }

    private function copyRoleRights(): void
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('authorization_rule');
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['role_id', 'privileges', 'permission'])
                ->where('resource_id = ?', self::OLD_RESOURCE)
        );
        foreach ($rows as $row) {
            $exists = $connection->fetchOne(
                $connection->select()
                    ->from($table, ['rule_id'])
                    ->where('role_id = ?', (int) $row['role_id'])
                    ->where('resource_id = ?', self::NEW_RESOURCE)
            );
            if ($exists !== false) {
                continue;
            }
            $connection->insert($table, [
                'role_id' => (int) $row['role_id'],
                'resource_id' => self::NEW_RESOURCE,
                'privileges' => $row['privileges'],
                'permission' => $row['permission'],
            ]);
        }
    }

    /**
     * `siteation_richsnippets/product/offer_mode` => `nebula_richsnippets/product/offer_mode`.
     */
    public static function newPath(string $path): string
    {
        return self::NEW_SECTION . substr($path, strlen(self::OLD_SECTION));
    }

    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * The class name before the move into Nebula_Seo, so a shop that ran it there does not run it again.
     *
     * @return string[]
     */
    public function getAliases(): array
    {
        return ['Nebula\\RichSnippets\\Setup\\Patch\\Data\\MigrateSiteationRichSnippets'];
    }
}
