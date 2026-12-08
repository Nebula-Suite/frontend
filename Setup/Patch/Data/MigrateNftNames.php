<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\StorefrontCore\Setup\Migration\StorefrontRename;

/**
 * Carry an install that ran the nft modules over to the storefront names: configuration at
 * every scope, admin role rules, stored class names and the old setup_module rows.
 */
class MigrateNftNames implements DataPatchInterface
{
    /**
     * @param StorefrontRename $rename
     */
    public function __construct(
        private readonly StorefrontRename $rename
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $this->rename->migrate();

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
