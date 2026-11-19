<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Schema\OfferShippingDetails;
use PHPUnit\Framework\TestCase;

class OfferShippingDetailsTest extends TestCase
{
    public function testNoRowsAddsNothing(): void
    {
        self::assertSame([], $this->builder([])->build());
    }

    public function testASingleCountryIsAnObjectWithDeliveryTime(): void
    {
        self::assertSame([
            'shippingDetails' => [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => '75.00', 'currency' => 'EUR'],
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'NL'],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 1, 'unitCode' => 'DAY'],
                    'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY'],
                ],
            ],
        ], $this->builder([$this->row('NL', '75.00', 0, 1, 1, 2)])->build());
    }

    public function testSeveralCountriesAreAListAndDaysNotStatedAreLeftOut(): void
    {
        $details = $this->builder([
            $this->row('NL', '0.00', -1, -1, 1, 1),
            $this->row('DE', '85.00', -1, -1, -1, -1),
        ])->build()['shippingDetails'];

        self::assertIsList($details);
        self::assertSame(
            ['@type' => 'ShippingDeliveryTime',
                'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 1, 'unitCode' => 'DAY']],
            $details[0]['deliveryTime']
        );
        self::assertSame('0.00', $details[0]['shippingRate']['value']);
        self::assertArrayNotHasKey('deliveryTime', $details[1]);
        self::assertSame('DE', $details[1]['shippingDestination']['addressCountry']);
    }

    /**
     * @return array{country: string, rate: string, handling_min: int, handling_max: int, transit_min: int, transit_max: int}
     */
    private function row(string $country, string $rate, int $hMin, int $hMax, int $tMin, int $tMax): array
    {
        return ['country' => $country, 'rate' => $rate, 'handling_min' => $hMin, 'handling_max' => $hMax,
            'transit_min' => $tMin, 'transit_max' => $tMax];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function builder(array $rows): OfferShippingDetails
    {
        $config = $this->createStub(Config::class);
        $config->method('getShippingDetails')->willReturn($rows);
        $store = $this->createStub(Store::class);
        $store->method('getBaseCurrencyCode')->willReturn('EUR');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new OfferShippingDetails($config, $storeManager);
    }
}
