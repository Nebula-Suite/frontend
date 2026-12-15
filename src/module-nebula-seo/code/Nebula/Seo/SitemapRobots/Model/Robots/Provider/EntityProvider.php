<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots\Provider;

use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\EntityRobotsResolver;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * Override: the product, category or CMS page's own nebula_robots value, else its page type default.
 * Only while the Sitemap & Robots master switch is on for the store view.
 */
class EntityProvider implements RobotsProviderInterface
{
    public function __construct(
        private readonly EntityRobotsResolver $resolver,
        private readonly Config $config
    ) {
    }

    public function provide(RobotsContext $context): ?string
    {
        if (!$context->hasEntity() || !$this->config->isEnabled($context->storeId)) {
            return null;
        }

        return $this->resolver->resolve((string) $context->entityType, (int) $context->entityId, $context->storeId);
    }
}
