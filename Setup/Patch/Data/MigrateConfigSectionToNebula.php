<?php

declare(strict_types=1);

namespace Nebula\Checkout\Setup\Patch\Data;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Move this module's stored configuration onto the nebula_checkout section.
 *
 *   siteation_checkout/<group>/<field> → nebula_checkout/<group>/<field>
 *
 * The same rename as nft-core's patch of this name, and a separate patch on
 * purpose. This module carries no Nebula dependency and installs on its own, so a
 * checkout-only store would never run a migration that lived in nft-core. Each
 * module migrates the section it owns.
 *
 * Idempotent: copy onto the new path preserving scope and scope_id, keeping a value
 * already stored there, then delete the old rows. Works on core_config_data directly
 * rather than through ScopeConfig, which would read a cache written before the rename.
 */
class MigrateConfigSectionToNebula implements DataPatchInterface
{
    private const OLD_SECTION = 'siteation_checkout';
    private const NEW_SECTION = 'nebula_checkout';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table)
                ->where('path LIKE ?', self::OLD_SECTION . '/%')
        );

        foreach ($rows as $row) {
            $newPath = self::NEW_SECTION . substr((string) $row['path'], strlen(self::OLD_SECTION));

            $connection->insertOnDuplicate(
                $table,
                [
                    'scope' => $row['scope'],
                    'scope_id' => (int) $row['scope_id'],
                    'path' => $newPath,
                    'value' => $row['value'],
                ],
                ['value' => new Expression('`value`')]
            );
        }

        if ($rows) {
            $connection->delete(
                $table,
                [$connection->quoteInto('path LIKE ?', self::OLD_SECTION . '/%')]
            );
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
