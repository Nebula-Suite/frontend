<?php

declare(strict_types=1);

namespace Nebula\Checkout\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Migrate the gateway-redirect-map config from the old NFT-core path to the
 * standalone checkout module's own path, across every scope it was saved in.
 *
 *   siteation_nft/checkout/gateway_redirect_map  (original)
 *   nebula_nft/checkout/gateway_redirect_map     (after the 2026-09-21 section rename)
 *     → nebula_checkout/payment/gateway_redirect_map
 *
 * TWO SOURCE PATHS, SO ORDER DOES NOT MATTER. nft-core's
 * MigrateConfigSectionToNebula rewrites the whole `siteation_nft/` section, this
 * row included, and the two patches live in different modules with no dependency
 * between them. Whichever runs first, one of the two spellings below matches.
 * Naming only the current spelling would make this patch silently do nothing on
 * exactly the stores that still need it.
 *
 * Idempotent: it upserts each old-path row onto the new path (preserving
 * scope / scope_id / value) and then deletes the old rows, so re-running is a
 * no-op. Operates directly on core_config_data — no ScopeConfig cache reliance.
 */
class MigrateGatewayRedirectMap implements DataPatchInterface
{
    private const OLD_PATHS = [
        'siteation_nft/checkout/gateway_redirect_map',
        'nebula_nft/checkout/gateway_redirect_map',
    ];
    private const NEW_PATH = 'nebula_checkout/payment/gateway_redirect_map';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $rows = $connection->fetchAll(
            $connection->select()->from($table)->where('path IN (?)', self::OLD_PATHS)
        );

        foreach ($rows as $row) {
            // Upsert onto the new path (unique key: scope, scope_id, path).
            $connection->insertOnDuplicate(
                $table,
                [
                    'scope' => $row['scope'],
                    'scope_id' => (int) $row['scope_id'],
                    'path' => self::NEW_PATH,
                    'value' => $row['value'],
                ],
                ['value']
            );
        }

        if ($rows) {
            $connection->delete($table, [$connection->quoteInto('path IN (?)', self::OLD_PATHS)]);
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
