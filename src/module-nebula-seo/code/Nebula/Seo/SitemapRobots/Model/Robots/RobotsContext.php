<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

/**
 * The page the robots pool decides for. A page request carries its full action name and query
 * parameters; the sitemap asks for an entity only, with an empty action name.
 */
class RobotsContext
{
    /**
     * @param string|null $entityType One of the RobotsMetaResolverInterface::ENTITY_* constants.
     * @param array<string, mixed> $params The request's query parameters.
     */
    public function __construct(
        public readonly int $storeId,
        public readonly ?string $entityType = null,
        public readonly ?int $entityId = null,
        public readonly string $fullActionName = '',
        public readonly array $params = []
    ) {
    }

    public function hasEntity(): bool
    {
        return $this->entityType !== null && $this->entityId !== null;
    }
}
