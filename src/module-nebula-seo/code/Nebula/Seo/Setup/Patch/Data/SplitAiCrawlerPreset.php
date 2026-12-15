<?php

declare(strict_types=1);

namespace Nebula\Seo\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * The AI crawlers preset blocked search, answer and training bots together. It now blocks training
 * bots only (Block AI Training Crawlers), so a website that had it on ends up with training
 * blocked and search allowed. The old rows are removed: the old path is no longer read.
 */
class SplitAiCrawlerPreset implements DataPatchInterface
{
    public const OLD_PATH = 'nebula_sitemap_robots/robots_txt/block_ai_crawlers';
    public const NEW_PATH = 'nebula_sitemap_robots/robots_txt/block_ai_training';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');
        $connection->startSetup();
        $rows = $connection->fetchAll(
            $connection->select()->from($table, ['scope', 'scope_id', 'value'])->where('path = ?', self::OLD_PATH)
        );
        $data = array_map(
            static fn (array $row): array => [$row['scope'], (int) $row['scope_id'], self::NEW_PATH, $row['value']],
            $rows
        );
        if ($data !== []) {
            // A row already under the new path at that scope wins.
            $connection->insertArray($table, ['scope', 'scope_id', 'path', 'value'], $data, AdapterInterface::INSERT_IGNORE);
            $connection->delete($table, ['path = ?' => self::OLD_PATH]);
        }
        $connection->endSetup();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
