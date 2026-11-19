<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\ResourceConnection;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\Setup\Patch\Data\AddRobotsAttributes;

/**
 * The per-entity robots resolver (#3): the entity's own nebula_robots value in the store view,
 * else the resolver it wraps (the page type default). Only core's four robots values count; an
 * empty or unknown value falls back.
 */
class EntityRobotsResolver implements RobotsMetaResolverInterface
{
    private const VALUES = ['INDEX,FOLLOW', 'NOINDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,NOFOLLOW'];

    public function __construct(
        private readonly RobotsMetaResolverInterface $fallback,
        private readonly ProductResource $productResource,
        private readonly CategoryResource $categoryResource,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function resolve(string $entityType, int $entityId, int $storeId): ?string
    {
        $value = $this->entityValue($entityType, $entityId, $storeId);

        return in_array($value, self::VALUES, true)
            ? $value
            : $this->fallback->resolve($entityType, $entityId, $storeId);
    }

    private function entityValue(string $entityType, int $entityId, int $storeId): mixed
    {
        $code = AddRobotsAttributes::ATTRIBUTE_CODE;

        return match ($entityType) {
            self::ENTITY_PRODUCT => $this->productResource->getAttributeRawValue($entityId, $code, $storeId),
            self::ENTITY_CATEGORY => $this->categoryResource->getAttributeRawValue($entityId, $code, $storeId),
            self::ENTITY_CMS_PAGE => $this->cmsPageValue($entityId),
            default => null,
        };
    }

    private function cmsPageValue(int $pageId): ?string
    {
        $connection = $this->resourceConnection->getConnection();
        $value = $connection->fetchOne(
            $connection->select()
                ->from($this->resourceConnection->getTableName('cms_page'), ['nebula_robots'])
                ->where('page_id = ?', $pageId)
        );

        return is_string($value) ? $value : null;
    }
}
