<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;

/**
 * Order level skip rules: no request for a canceled or fully refunded order, nor for a guest order
 * (only signed in customers may write a review, owner 2026-11-02).
 */
class OrderSkip
{
    public const CANCELED = 'canceled';
    public const REFUNDED = 'refunded';
    public const GUEST = 'guest';

    /**
     * @param OrderInterface $order
     * @return string|null the skip reason, or null when the order qualifies
     */
    public function reason(OrderInterface $order): ?string
    {
        if ($order->getState() === Order::STATE_CANCELED) {
            return self::CANCELED;
        }
        $refunded = (float) $order->getBaseTotalRefunded();
        if ($refunded > 0 && $refunded >= (float) $order->getBaseGrandTotal() - 0.0001) {
            return self::REFUNDED;
        }
        if ((int) $order->getCustomerId() < 1 || $order->getCustomerIsGuest()) {
            return self::GUEST;
        }

        return null;
    }
}
