<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Api;

/**
 * The robots meta seam: which robots value one product, category or CMS page gets.
 *
 * The preference (Model\Robots\EntityRobotsResolver, #3) returns the entity's own nebula_robots
 * value when it has one, else the page type default from the module settings
 * (Model\Robots\PageTypeDefaultResolver), which it wraps.
 */
interface RobotsMetaResolverInterface
{
    public const ENTITY_PRODUCT = HreflangAlternatesProviderInterface::ENTITY_PRODUCT;
    public const ENTITY_CATEGORY = HreflangAlternatesProviderInterface::ENTITY_CATEGORY;
    public const ENTITY_CMS_PAGE = HreflangAlternatesProviderInterface::ENTITY_CMS_PAGE;

    /**
     * The robots value for $entityId in $storeId, such as NOINDEX,FOLLOW, or null to leave the
     * page as Magento renders it (the Design > Search Engine Robots default).
     *
     * @param string $entityType One of the ENTITY_* constants.
     */
    public function resolve(string $entityType, int $entityId, int $storeId): ?string;
}
