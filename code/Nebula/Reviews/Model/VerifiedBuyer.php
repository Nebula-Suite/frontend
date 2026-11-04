<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;

/**
 * Did this customer buy this product? Looks for an order item on the product or any of its variants
 * (a configurable's order lines carry both the parent and the child id), in an order that is being
 * processed or complete. Canceled, closed, pending and held orders do not count.
 */
class VerifiedBuyer
{
    private const STATES = [Order::STATE_PROCESSING, Order::STATE_COMPLETE];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ParentProduct $parentProduct
    ) {
    }

    /**
     * The newest qualifying order id, or null when the customer never bought the product.
     */
    public function findOrderId(int $customerId, int $productId): ?int
    {
        if ($customerId < 1 || $productId < 1) {
            return null;
        }
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->from(['o' => $this->resource->getTableName('sales_order', 'sales')], ['entity_id'])
            ->join(['i' => $this->resource->getTableName('sales_order_item', 'sales')], 'i.order_id = o.entity_id', [])
            ->where('o.customer_id = ?', $customerId)
            ->where('o.state IN (?)', self::STATES)
            ->where('i.product_id IN (?)', $this->parentProduct->withChildren($productId))
            ->order('o.entity_id DESC')
            ->limit(1);
        $orderId = $connection->fetchOne($select);

        return $orderId === false ? null : (int) $orderId;
    }
}
