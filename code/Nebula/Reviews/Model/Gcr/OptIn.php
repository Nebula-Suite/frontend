<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Gcr;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The data Google's `surveyoptin.render()` takes for one order. Product GTINs are optional for
 * Google and not sent: the catalog has no GTIN attribute to read them from.
 */
class OptIn
{
    /**
     * @param Config $config
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        private readonly Config $config,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param OrderInterface $order
     * @return array{merchant_id: int, order_id: string, email: string, delivery_country: string,
     *     estimated_delivery_date: string, opt_in_style: string, lang: string}|null
     *     null when the store has no opt-in or the order lacks an email or a country
     */
    public function forOrder(OrderInterface $order): ?array
    {
        $storeId = (int) $order->getStoreId();
        $merchantId = $this->config->merchantId($storeId);
        $email = trim((string) $order->getCustomerEmail());
        $country = $this->deliveryCountry($order);
        $createdAt = (string) $order->getCreatedAt();
        if ($merchantId === null || $email === '' || $country === null || $createdAt === '') {
            return null;
        }

        return [
            'merchant_id' => $merchantId,
            'order_id' => (string) $order->getIncrementId(),
            'email' => $email,
            'delivery_country' => $country,
            'estimated_delivery_date' => $this->deliveryDate($createdAt, $storeId),
            'opt_in_style' => $this->config->position($storeId),
            'lang' => $this->config->language($storeId),
        ];
    }

    /**
     * @param OrderInterface $order
     * @return string|null the shipping country, or the billing country for an order without shipping
     */
    private function deliveryCountry(OrderInterface $order): ?string
    {
        $address = method_exists($order, 'getShippingAddress') ? $order->getShippingAddress() : null;
        $address = $address ?: $order->getBillingAddress();
        $country = $address ? strtoupper(trim((string) $address->getCountryId())) : '';

        return preg_match('/^[A-Z]{2}$/', $country) ? $country : null;
    }

    /**
     * @param string $createdAt the order's UTC timestamp as stored
     * @param int $storeId
     * @return string Y-m-d in the store's time zone, the setting's number of days after the order
     */
    private function deliveryDate(string $createdAt, int $storeId): string
    {
        $zone = new \DateTimeZone($this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, $storeId));

        return (new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')))
            ->setTimezone($zone)
            ->modify(sprintf('+%d days', $this->config->deliveryDays($storeId)))
            ->format('Y-m-d');
    }
}
