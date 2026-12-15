<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Sitemap;

/**
 * Which entity each sitemap URL belongs to, per store, for the run that is generating.
 *
 * Core sitemap items carry only a URL. The entity type and id are known one step earlier, in the
 * sitemap resource collections, so Plugin\Sitemap\RecordEntities writes them here while core
 * collects its items, and Model\Sitemap\HreflangLinks reads them back per row.
 */
class EntityIndex
{
    /** @var array<int, array<string, array{string, int}>> store id => url => [entity type, entity id] */
    private array $entries = [];

    public function reset(int $storeId): void
    {
        unset($this->entries[$storeId]);
    }

    public function add(int $storeId, string $url, string $entityType, int $entityId): void
    {
        $this->entries[$storeId][$url] = [$entityType, $entityId];
    }

    public function remove(int $storeId, string $url): void
    {
        unset($this->entries[$storeId][$url]);
    }

    /**
     * @return array{string, int}|null [entity type, entity id]
     */
    public function find(int $storeId, string $url): ?array
    {
        return $this->entries[$storeId][$url] ?? null;
    }
}
