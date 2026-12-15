<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Sitemap;

use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;

/**
 * RecordEntities for the batch product resource, which streams its products from a generator.
 *
 * The stream is wrapped, not read into memory, which would defeat the batch method. Each product is
 * indexed while its row is written and forgotten when the next one is asked for, so the index stays
 * one entry long however large the catalog is.
 */
class RecordBatchProducts
{
    public function __construct(
        private readonly Config $config,
        private readonly EntityIndex $index,
        private readonly IndexabilityResolverInterface $indexability
    ) {
    }

    /**
     * @param Product $subject
     * @param iterable<DataObject>|false $result
     * @param int|string $storeId
     * @return iterable<DataObject>|false
     */
    public function afterGetCollection(Product $subject, $result, $storeId)
    {
        $storeId = (int) $storeId;
        if (!is_iterable($result) || !$this->config->isEnabled($storeId)) {
            return $result;
        }

        return $this->record($result, $storeId);
    }

    /**
     * @param iterable<DataObject> $products
     * @param int $storeId
     * @return \Generator<DataObject>
     */
    private function record(iterable $products, int $storeId): \Generator
    {
        foreach ($products as $product) {
            $entityId = (int) $product->getId();
            $url = (string) $product->getUrl();
            if ($entityId > 0) {
                if (!$this->indexability->isIndexable(Provider::ENTITY_PRODUCT, $entityId, $storeId)) {
                    continue;
                }
                $this->index->add($storeId, $url, Provider::ENTITY_PRODUCT, $entityId);
            }

            yield $product;

            if ($entityId > 0) {
                $this->index->remove($storeId, $url);
            }
        }
    }
}
