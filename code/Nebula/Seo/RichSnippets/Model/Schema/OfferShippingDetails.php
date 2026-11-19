<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * `shippingDetails` for the product Offer: one OfferShippingDetails per configured country, with the
 * rate in the store's base currency (the currency of the Offer price) and the handling and transit days
 * as a ShippingDeliveryTime. A single country prints as an object, several as a list. The rows are
 * the same for every product and every visitor, so the node is safe in the full page cache.
 */
class OfferShippingDetails
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The properties to add to the Offer: `shippingDetails`, or nothing when no country is configured.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $rows = $this->config->getShippingDetails();
        if ($rows === []) {
            return [];
        }
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $currency = (string) $store->getBaseCurrencyCode();

        $details = [];
        foreach ($rows as $row) {
            $node = [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => $row['rate'], 'currency' => $currency],
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => $row['country']],
            ];
            $deliveryTime = [];
            foreach (['handling' => 'handlingTime', 'transit' => 'transitTime'] as $range => $property) {
                $min = $row[$range . '_min'];
                $max = $row[$range . '_max'];
                if ($min >= 0) {
                    $deliveryTime[$property] = [
                        '@type' => 'QuantitativeValue',
                        'minValue' => $min,
                        'maxValue' => $max,
                        'unitCode' => 'DAY',
                    ];
                }
            }
            if ($deliveryTime !== []) {
                $node['deliveryTime'] = ['@type' => 'ShippingDeliveryTime'] + $deliveryTime;
            }
            $details[] = $node;
        }

        return ['shippingDetails' => count($details) === 1 ? $details[0] : $details];
    }
}
