<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * The default robots resolver: the page type default from the module settings. The entity id is
 * not read here; it is in the contract for the per-entity resolver that wraps this one.
 */
class PageTypeDefaultResolver implements RobotsMetaResolverInterface
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    public function resolve(string $entityType, int $entityId, int $storeId): ?string
    {
        return $this->config->getDefaultRobots($entityType, $storeId);
    }
}
