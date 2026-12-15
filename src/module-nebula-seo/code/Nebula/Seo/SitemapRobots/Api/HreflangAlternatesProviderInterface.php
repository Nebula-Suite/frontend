<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Api;

/**
 * The hreflang seam: which store views link to each other for one entity, at which URL.
 *
 * The default implementation (Model\Hreflang\StoreLocaleAlternatesProvider) builds the set from
 * store locales and url_rewrite. When Nebula Canonical & Hreflang (Pro) is installed, a bridge
 * module replaces the preference with one that delegates to its language graph, so the page head
 * and the sitemap print the same set. The entity types and the entry shape match that graph on
 * purpose, which keeps the bridge a one-line delegate.
 */
interface HreflangAlternatesProviderInterface
{
    public const ENTITY_PRODUCT = 'catalog_product';
    public const ENTITY_CATEGORY = 'catalog_category';
    public const ENTITY_CMS_PAGE = 'cms_page';
    public const ENTITY_LANDING_PAGE = 'nebula_landing_page';

    /**
     * Alternates for $entityId as seen from $currentStoreId, the current store included (self
     * reference). One entry per hreflang code and per URL; exactly one entry carries
     * is_x_default when the x-default store view has the entity. Empty when the entity has no URL
     * in the current store.
     *
     * @param string $entityType One of the ENTITY_* constants.
     * @return list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}>
     */
    public function getAlternates(string $entityType, int $entityId, int $currentStoreId): array;
}
