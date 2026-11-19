<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Sitemap;

use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Sitemap\Model\ResourceModel\Catalog\Product;
use Magento\Sitemap\Model\ResourceModel\Cms\Page;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;

/**
 * Records the entity behind every product, category and CMS page URL the core sitemap collects, and
 * drops the ones whose effective robots is NOINDEX (#5).
 * Declared on the three standard sitemap resource models. The batch generation method reuses the
 * category and CMS page ones; its product resource streams and has RecordBatchProducts.
 */
class RecordEntities
{
    public function __construct(
        private readonly Config $config,
        private readonly EntityIndex $index,
        private readonly IndexabilityResolverInterface $indexability
    ) {
    }

    /**
     * @param Product|Category|Page $subject
     * @param DataObject[]|false $result
     * @param int|string $storeId
     * @return DataObject[]|false
     */
    public function afterGetCollection(object $subject, $result, $storeId)
    {
        $storeId = (int) $storeId;
        $entityType = $this->entityType($subject);
        if (!is_array($result) || $entityType === null || !$this->config->isEnabled($storeId)) {
            return $result;
        }

        foreach ($result as $key => $item) {
            $entityId = (int) $item->getId();
            if ($entityId <= 0) {
                continue;
            }
            if (!$this->indexability->isIndexable($entityType, $entityId, $storeId)) {
                unset($result[$key]);
                continue;
            }
            $this->index->add($storeId, (string) $item->getUrl(), $entityType, $entityId);
        }

        return $result;
    }

    private function entityType(object $subject): ?string
    {
        return match (true) {
            $subject instanceof Product => Provider::ENTITY_PRODUCT,
            $subject instanceof Category => Provider::ENTITY_CATEGORY,
            $subject instanceof Page => Provider::ENTITY_CMS_PAGE,
            default => null,
        };
    }
}
