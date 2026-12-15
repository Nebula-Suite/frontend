<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

/**
 * The product, category or CMS page the current request renders, as Observer\RecordRobotsEntity
 * saw it loaded. Shared (etc/di.xml), so the robots plugin reads what the observer wrote.
 */
class CurrentEntity
{
    /** @var array{0: string, 1: int}|null */
    private ?array $entity = null;

    public function set(string $entityType, int $entityId): void
    {
        $this->entity = [$entityType, $entityId];
    }

    /**
     * @return array{0: string, 1: int}|null The entity type and id, or null on any other page.
     */
    public function get(): ?array
    {
        return $this->entity;
    }
}
