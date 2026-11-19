<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Catalog\Model\Indexer\Product\Price\PriceTableResolver;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Model\Indexer\CustomerGroupDimensionProvider;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\DimensionFactory;
use Magento\Store\Model\Indexer\WebsiteDimensionProvider;

/**
 * The guest (NOT LOGGED IN, group 0) price of a product from the price index.
 *
 * Never the price in the request context: Commerce365 swaps in a customer's Business Central price
 * for logged-in customers, and the full page cache varies by customer group, not by customer, so a
 * B2B price printed in the HTML could be cached and shown to someone else. The index row for group 0
 * is the same for every visitor.
 */
class GuestPrice
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly PriceTableResolver $priceTableResolver,
        private readonly DimensionFactory $dimensionFactory
    ) {
    }

    /**
     * The lowest guest price (min_price, else final_price) in base currency, or null when the
     * product has no index row for this website.
     */
    public function get(int $productId, int $websiteId): ?float
    {
        return $this->getMany([$productId], $websiteId)[$productId] ?? null;
    }

    /**
     * The guest prices of several products in one query (variants, grouped and bundle items), keyed by
     * product id. A product without an index row has no key.
     *
     * @param list<int> $productIds
     * @return array<int, float>
     */
    public function getMany(array $productIds, int $websiteId): array
    {
        if ($productIds === []) {
            return [];
        }
        $groupId = GroupInterface::NOT_LOGGED_IN_ID;
        $table = $this->priceTableResolver->resolve('catalog_product_index_price', [
            $this->dimensionFactory->create(CustomerGroupDimensionProvider::DIMENSION_NAME, (string) $groupId),
            $this->dimensionFactory->create(WebsiteDimensionProvider::DIMENSION_NAME, (string) $websiteId),
        ]);
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($table, ['entity_id', 'final_price', 'min_price'])
            ->where('entity_id IN (?)', $productIds)
            ->where('customer_group_id = ?', $groupId)
            ->where('website_id = ?', $websiteId);

        $prices = [];
        foreach ($connection->fetchAll($select) as $row) {
            $price = $row['min_price'] ?? $row['final_price'] ?? null;
            if ($price !== null) {
                $prices[(int) $row['entity_id']] = (float) $price;
            }
        }

        return $prices;
    }
}
