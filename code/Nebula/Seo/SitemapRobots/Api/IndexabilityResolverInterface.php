<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Api;

/**
 * Whether search engines may index one product, category or CMS page, for the XML sitemap and for
 * any hreflang module that skips noindex pages.
 */
interface IndexabilityResolverInterface
{
    public const ENTITY_PRODUCT = RobotsMetaResolverInterface::ENTITY_PRODUCT;
    public const ENTITY_CATEGORY = RobotsMetaResolverInterface::ENTITY_CATEGORY;
    public const ENTITY_CMS_PAGE = RobotsMetaResolverInterface::ENTITY_CMS_PAGE;

    /**
     * False when the effective robots value of $entityId in $storeId contains NOINDEX.
     *
     * @param string $entityType One of the ENTITY_* constants.
     */
    public function isIndexable(string $entityType, int $entityId, int $storeId): bool;
}
