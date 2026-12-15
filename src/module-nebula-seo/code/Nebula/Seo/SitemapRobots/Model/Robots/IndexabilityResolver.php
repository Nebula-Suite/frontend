<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;

/**
 * Indexability from the robots meta seam (#3, #4). When the seam has no value the page renders
 * with core's Design > Search Engine Robots default, so that default decides.
 */
class IndexabilityResolver implements IndexabilityResolverInterface
{
    private const CORE_DEFAULT = 'design/search_engine_robots/default_robots';

    public function __construct(
        private readonly RobotsMetaResolverInterface $robots,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isIndexable(string $entityType, int $entityId, int $storeId): bool
    {
        $value = $this->robots->resolve($entityType, $entityId, $storeId)
            ?? (string) $this->scopeConfig->getValue(self::CORE_DEFAULT, ScopeInterface::SCOPE_STORE, $storeId);

        return !str_contains(strtoupper($value), 'NOINDEX');
    }
}
