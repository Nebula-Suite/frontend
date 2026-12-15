<?php

declare(strict_types=1);

namespace Nebula\Seo\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\Seo\SitemapRobots\Model\Attribute\Source\Robots;

/**
 * Points nebula_robots at the source model in Nebula_Seo (#2). Shops that installed the attribute
 * from nebula/module-sitemap-robots keep the old class name, which no longer exists, and the
 * product and category edit forms fail on it. AddRobotsAttributes is aliased, so it does not rerun.
 */
class RenameRobotsSourceModel implements DataPatchInterface
{
    public const OLD_SOURCE_MODEL = 'Nebula\\SitemapRobots\\Model\\Attribute\\Source\\Robots';

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param EavSetupFactory $eavSetupFactory
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * Rewrites the source model on each entity type that still stores the old name.
     *
     * @return self
     */
    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        foreach ([Product::ENTITY, Category::ENTITY] as $entityType) {
            $sourceModel = $eavSetup->getAttribute(
                $entityType,
                AddRobotsAttributes::ATTRIBUTE_CODE,
                'source_model'
            );
            if ($sourceModel !== self::OLD_SOURCE_MODEL) {
                continue;
            }
            $eavSetup->updateAttribute(
                $entityType,
                AddRobotsAttributes::ATTRIBUTE_CODE,
                'source_model',
                Robots::class
            );
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddRobotsAttributes::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
