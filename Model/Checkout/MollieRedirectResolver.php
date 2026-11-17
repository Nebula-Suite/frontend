<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Checkout;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Nebula\Checkout\Api\V1\CheckoutRedirectResolverInterface;

/**
 * Post-placeOrder redirect for Mollie.
 *
 * Mollie does NOT expose a static `order_place_redirect_url`; after the order is
 * placed it stores a per-order PaymentToken and expects the shopper to hit
 * `mollie/checkout/redirect?paymentToken=<token>`, where Mollie's own controller
 * starts the transaction (the API call) and redirects to the hosted checkout.
 * A static `method_code → route` map is therefore insufficient — the token is
 * dynamic — so this resolver reads the token off the placed order and builds
 * that URL.
 *
 * Mollie is an OPTIONAL dependency: this module must load/run without it. So the
 * Mollie service contract is resolved lazily and guarded by `interface_exists` —
 * no constructor type-hint on a Mollie class that would break DI compilation on
 * an install without Mollie. When Mollie is absent this resolver simply returns
 * null and the caller falls through to the next mechanism. (Magento core uses the
 * same ObjectManager-for-optional-deps pattern, e.g.
 * Magento\Catalog\CustomerData\CompareProducts.)
 */
class MollieRedirectResolver implements CheckoutRedirectResolverInterface
{
    private const MOLLIE_TOKEN_REPOSITORY = \Mollie\Payment\Api\PaymentTokenRepositoryInterface::class;
    private const REDIRECT_ROUTE = 'mollie/checkout/redirect';

    public function __construct(
        private readonly UrlInterface $url
    ) {
    }

    public function resolve(OrderInterface $order): ?string
    {
        // Mollie not installed → not our concern.
        if (!interface_exists(self::MOLLIE_TOKEN_REPOSITORY)) {
            return null;
        }

        /** @var \Mollie\Payment\Api\PaymentTokenRepositoryInterface $repository */
        $repository = ObjectManager::getInstance()->get(self::MOLLIE_TOKEN_REPOSITORY);
        $token = $repository->getByOrder($order);
        if ($token === null || (string) $token->getToken() === '') {
            // Order not paid via Mollie (or no token yet) — let another resolver / the
            // gateway config / the success page handle it.
            return null;
        }

        // Query-string form (mollie/checkout/redirect?paymentToken=…) — how Mollie's
        // own controller builds it; its execute() reads getParam('paymentToken').
        return $this->url->getUrl(self::REDIRECT_ROUTE, ['_query' => ['paymentToken' => $token->getToken()]]);
    }
}
