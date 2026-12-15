<?php

declare(strict_types=1);

namespace Nebula\Seo\Setup\Patch\Data;

use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Installs that already ran AddRobotsAttributes have a product search index built without a clean
 * mapping for nebula_robots (#23). Invalidate it once so the next reindex rebuilds the mapping.
 */
class InvalidateSearchIndexForRobots implements DataPatchInterface
{
    public function __construct(private readonly IndexerRegistry $indexerRegistry)
    {
    }

    public function apply(): self
    {
        $this->indexerRegistry->get('catalogsearch_fulltext')->invalidate();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddRobotsAttributes::class];
    }

    /**
     * The class name before the move into Nebula_Seo, so a shop that ran it there does not run it again.
     *
     * @return string[]
     */
    public function getAliases(): array
    {
        return ['Nebula\\SitemapRobots\\Setup\\Patch\\Data\\InvalidateSearchIndexForRobots'];
    }
}
