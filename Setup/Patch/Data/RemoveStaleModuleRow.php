<?php

declare(strict_types=1);

namespace Nebula\ProductLabelStorefront\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Removes the `setup_module` row of the module's former name, `Nebula_ProductLabelNft`.
 *
 * The module has no schema or config of its own, so the row is the only thing the old name leaves behind.
 */
class RemoveStaleModuleRow implements DataPatchInterface
{
    public const OLD_MODULE = 'Nebula_ProductLabelNft';

    /**
     * @param \Magento\Framework\Setup\ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        $this->moduleDataSetup->getConnection()->delete(
            $this->moduleDataSetup->getTable('setup_module'),
            ['module = ?' => self::OLD_MODULE]
        );

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function getAliases(): array
    {
        return [];
    }
}
