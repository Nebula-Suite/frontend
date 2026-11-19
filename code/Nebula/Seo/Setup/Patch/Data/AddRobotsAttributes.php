<?php

declare(strict_types=1);

namespace Nebula\Seo\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\Seo\SitemapRobots\Model\Attribute\Source\Robots;

/**
 * The nebula_robots attribute on products and categories (#3): a robots value per entity and
 * store view, empty for the page type default. CMS pages get a column instead (db_schema.xml).
 */
class AddRobotsAttributes implements DataPatchInterface, PatchRevertableInterface
{
    public const ATTRIBUTE_CODE = 'nebula_robots';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        foreach ([Product::ENTITY, Category::ENTITY] as $entityType) {
            $eavSetup->addAttribute($entityType, self::ATTRIBUTE_CODE, [
                'type' => 'varchar',
                'label' => 'Robots',
                'input' => 'select',
                'source' => Robots::class,
                'global' => Attribute::SCOPE_STORE,
                'required' => false,
                'user_defined' => false,
                'default' => '',
                'visible' => true,
                'group' => 'Search Engine Optimization',
                'sort_order' => 100,
                'note' => 'Empty uses the robots default for this page type from Nebula Sitemap & Robots.',
            ]);
        }
        // The attribute is added without Magento's attribute-save plugin, so the live search index
        // does not know it. Rebuild the mapping (#23).
        $this->indexerRegistry->get('catalogsearch_fulltext')->invalidate();

        return $this;
    }

    public function revert(): void
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        $eavSetup->removeAttribute(Product::ENTITY, self::ATTRIBUTE_CODE);
        $eavSetup->removeAttribute(Category::ENTITY, self::ATTRIBUTE_CODE);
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
        return ['Nebula\\SitemapRobots\\Setup\\Patch\\Data\\AddRobotsAttributes'];
    }
}
