<?php

declare(strict_types=1);

namespace Nebula\Checkout\Setup\Patch\Data;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Migrate the gateway-redirect-map config from the old Nebula Storefront-core path to the
 * standalone checkout module's own path, across every scope it was saved in.
 *
 *   siteation_nft/checkout/gateway_redirect_map  (original)
 *   nebula_nft/checkout/gateway_redirect_map     (after the 2026-09-21 section rename)
 *   nebula_storefront/checkout/gateway_redirect_map     (after the storefront rename)
 *     → nebula_checkout/payment/gateway_redirect_map
 *
 * THREE SOURCE PATHS, SO ORDER DOES NOT MATTER. nft-core's
 * MigrateConfigSectionToNebula rewrites the whole `siteation_nft/` section, this
 * row included, and the two patches live in different modules with no dependency
 * between them. Whichever runs first, one of the spellings below matches.
 * Naming only the current spelling would make this patch silently do nothing on
 * exactly the stores that still need it.
 *
 * Idempotent: it upserts each old-path row onto the new path (preserving
 * scope / scope_id / value) and then deletes the old rows, so re-running is a
 * no-op. Operates directly on core_config_data — no ScopeConfig cache reliance.
 */
class MigrateGatewayRedirectMap implements DataPatchInterface
{
    /** Oldest first: a later spelling is newer and wins when several exist at one scope. */
    public const OLD_PATHS = [
        'siteation_nft/checkout/gateway_redirect_map',
        'nebula_nft/checkout/gateway_redirect_map',
        'nebula_storefront/checkout/gateway_redirect_map',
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

        usort(
            $rows,
            static fn (array $a, array $b): int => array_search($b['path'], self::OLD_PATHS, true)
                <=> array_search($a['path'], self::OLD_PATHS, true)
        );

        foreach ($rows as $row) {
            // Newest spelling first; every later row at the same scope keeps what is already stored,
            // which also lets a value already under the new path win.
            $connection->insertOnDuplicate(
                $table,
                [
                    'scope' => $row['scope'],
                    'scope_id' => (int) $row['scope_id'],
                    'path' => self::NEW_PATH,
                    'value' => $row['value'],
                ],
                ['value' => new Expression('`value`')]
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
