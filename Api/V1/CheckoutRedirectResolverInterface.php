<?php

declare(strict_types=1);

namespace Nebula\Checkout\Api\V1;

use Magento\Sales\Api\Data\OrderInterface;

/**
 * Resolves where the native checkout should send the shopper after an order is
 * placed, for gateways that need more than a static `order_place_redirect_url`.
 *
 * Implementations inspect the placed order and return an absolute redirect URL,
 * or null when they do not apply — so several can be chained (the first non-null
 * wins). This is the extension point for redirect PSPs whose redirect target is
 * dynamic per order (e.g. Mollie's per-order paymentToken), keeping
 * {@see \Nebula\Checkout\Controller\Checkout\PaymentInformation} generic — it
 * never switches on a method code. Bind implementations via di.xml.
 */
interface CheckoutRedirectResolverInterface
{
    /**
     * @return string|null Absolute redirect URL, or null if this resolver does not apply.
     */
    public function resolve(OrderInterface $order): ?string;
}
