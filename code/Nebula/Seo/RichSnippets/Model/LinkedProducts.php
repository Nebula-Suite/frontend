<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Link\Product\Collection;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The products a product links to as related, up-sell or cross-sell, in link position order: only
 * the ones a visitor of this store view can open (enabled, in the store, visible in the catalog or
 * search), so every link in the snippet points at a real page.
 */
class LinkedProducts
{
    public const RELATED = 'related';
    public const UPSELL = 'upsell';
    public const CROSSSELL = 'crosssell';
    public const TYPES = [self::RELATED, self::UPSELL, self::CROSSSELL];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly Visibility $visibility
    ) {
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    public function get(Product $product, string $type, int $limit): array
    {
        $collection = match ($type) {
            self::RELATED => $product->getRelatedProductCollection(),
            self::UPSELL => $product->getUpSellProductCollection(),
            self::CROSSSELL => $product->getCrossSellProductCollection(),
            default => null,
        };
        if (!$collection instanceof Collection || $limit < 1) {
            return [];
        }

        $collection->addAttributeToSelect(['name', 'url_key'])
            ->addStoreFilter((int) $this->storeManager->getStore()->getId())
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setVisibility($this->visibility->getVisibleInSiteIds())
            ->addUrlRewrite()
            ->setPositionOrder()
            ->setPageSize($limit);

        $products = [];
        foreach ($collection as $linked) {
            /** @var Product $linked */
            if ((int) $linked->getId() === (int) $product->getId()) {
                continue;
            }
            $products[] = [
                'name' => (string) $linked->getName(),
                'url' => (string) $linked->getProductUrl(),
            ];
        }

        return $products;
    }
}
