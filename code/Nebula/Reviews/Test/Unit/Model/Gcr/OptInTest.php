<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Gcr;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Nebula\Reviews\Model\Gcr\Config;
use Nebula\Reviews\Model\Gcr\OptIn;
use PHPUnit\Framework\TestCase;

class OptInTest extends TestCase
{
    /**
     * @param array<string, mixed> $values config path => value
     * @return OptIn
     */
    private function optIn(array $values): OptIn
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path): mixed => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(fn (string $path): bool => !empty($values[$path]));
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');

        return new OptIn(new Config($scopeConfig), $timezone);
    }

    /**
     * @param string|null $shippingCountry null for an order without a shipping address
     * @param string $billingCountry
     * @param string $email
     * @return Order
     */
    private function order(?string $shippingCountry = 'nl', string $billingCountry = 'BE', string $email = 'a@example.com'): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getIncrementId')->willReturn('000000042');
        $order->method('getCustomerEmail')->willReturn($email);
        $order->method('getCreatedAt')->willReturn('2026-11-19 23:30:00');
        $shipping = null;
        if ($shippingCountry !== null) {
            $shipping = $this->createStub(Address::class);
            $shipping->method('getCountryId')->willReturn($shippingCountry);
        }
        $billing = $this->createStub(Address::class);
        $billing->method('getCountryId')->willReturn($billingCountry);
        $order->method('getShippingAddress')->willReturn($shipping);
        $order->method('getBillingAddress')->willReturn($billing);

        return $order;
    }

    /** @return array<string, mixed> */
    private function enabled(): array
    {
        return [
            Config::XML_ENABLED => '1',
            Config::XML_MERCHANT_ID => '123456',
            Config::XML_DELIVERY_DAYS => '3',
            Config::XML_POSITION => 'BOTTOM_TRAY',
            Config::XML_LOCALE => 'nl_NL',
        ];
    }

    public function testBuildsTheSurveyDataInTheStoreTimeZone(): void
    {
        self::assertSame([
            'merchant_id' => 123456,
            'order_id' => '000000042',
            'email' => 'a@example.com',
            'delivery_country' => 'NL',
            'estimated_delivery_date' => '2026-11-23',
            'opt_in_style' => 'BOTTOM_TRAY',
            'lang' => 'nl',
        ], $this->optIn($this->enabled())->forOrder($this->order()));
    }

    public function testOrderWithoutShippingUsesTheBillingCountry(): void
    {
        $data = $this->optIn($this->enabled())->forOrder($this->order(null));

        self::assertSame('BE', $data['delivery_country'] ?? null);
    }

    public function testNothingWhenDisabledOrWithoutMerchantId(): void
    {
        self::assertNull($this->optIn([Config::XML_ENABLED => '0'] + $this->enabled())->forOrder($this->order()));
        self::assertNull($this->optIn([Config::XML_MERCHANT_ID => ''] + $this->enabled())->forOrder($this->order()));
        self::assertNull($this->optIn([Config::XML_MERCHANT_ID => 'GMC-1'] + $this->enabled())->forOrder($this->order()));
    }

    public function testNothingWithoutEmailOrCountry(): void
    {
        self::assertNull($this->optIn($this->enabled())->forOrder($this->order('nl', 'BE', ' ')));
        self::assertNull($this->optIn($this->enabled())->forOrder($this->order(null, '')));
    }

    public function testUnknownSettingsFallBack(): void
    {
        $data = $this->optIn([Config::XML_POSITION => 'SIDEWAYS', Config::XML_DELIVERY_DAYS => null, Config::XML_LOCALE => 'pt_BR'] + $this->enabled())
            ->forOrder($this->order());

        self::assertSame('CENTER_DIALOG', $data['opt_in_style'] ?? null);
        self::assertSame('2026-11-25', $data['estimated_delivery_date'] ?? null);
        self::assertSame('pt_BR', $data['lang'] ?? null);
    }
}
