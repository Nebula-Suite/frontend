<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Magento\Sales\Api\Data\OrderInterface;
use Nebula\Reviews\Model\ParentProduct;

/**
 * The products an order's request email links to: one per product, a variant mapped to its parent
 * (reviews live on the parent), in order line order.
 */
class ProductPicker
{
    /**
     * @param ParentProduct $parentProduct
     */
    public function __construct(
        private readonly ParentProduct $parentProduct
    ) {
    }

    /**
     * @param OrderInterface $order
     * @return list<int> product ids
     */
    public function pick(OrderInterface $order): array
    {
        $ids = [];
        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId() || (int) $item->getProductId() < 1) {
                continue;
            }
            $ids[] = $this->parentProduct->resolve((int) $item->getProductId());
        }

        return array_values(array_unique($ids));
    }
}
