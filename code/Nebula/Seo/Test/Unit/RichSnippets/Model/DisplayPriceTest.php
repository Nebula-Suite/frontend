<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Directory\Model\PriceCurrency;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DisplayPriceTest extends TestCase
{
    /**
     * @return array<string, array{int, bool}>
     */
    public static function displayTypes(): array
    {
        return [
            'excluding tax' => [TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX, false],
            'including tax' => [TaxConfig::DISPLAY_TYPE_INCLUDING_TAX, true],
            'both shows including tax' => [TaxConfig::DISPLAY_TYPE_BOTH, true],
        ];
    }

    #[DataProvider('displayTypes')]
    public function testTaxFollowsTheDisplaySetting(int $type, bool $expectIncluding): void
    {
        $catalogHelper = $this->createMock(CatalogHelper::class);
        $catalogHelper->expects(self::once())->method('getTaxPrice')
            ->with(self::anything(), 10.0, $expectIncluding)
            ->willReturn(12.1);

        self::assertSame(12.1, $this->displayPrice($catalogHelper, $type, 1.0)->amount($this->createStub(Product::class), 10.0));
    }

    public function testPriceIsConvertedToTheDisplayCurrency(): void
    {
        $catalogHelper = $this->createStub(CatalogHelper::class);
        $catalogHelper->method('getTaxPrice')->willReturn(10.0);

        $displayPrice = $this->displayPrice($catalogHelper, TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX, 1.1);

        self::assertSame(11.0, $displayPrice->amount($this->createStub(Product::class), 10.0));
        self::assertSame('USD', $displayPrice->currency());
    }

    private function displayPrice(CatalogHelper $catalogHelper, int $type, float $rate): DisplayPrice
    {
        $store = $this->createStub(Store::class);
        $store->method('getCurrentCurrencyCode')->willReturn('USD');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $taxConfig = $this->createStub(TaxConfig::class);
        $taxConfig->method('getPriceDisplayType')->willReturn($type);
        $priceCurrency = $this->createStub(PriceCurrency::class);
        $priceCurrency->method('convert')->willReturnCallback(static fn (float $amount): float => $amount * $rate);
        $group = $this->createStub(GroupInterface::class);
        $group->method('getTaxClassId')->willReturn(3);
        $groups = $this->createStub(GroupRepositoryInterface::class);
        $groups->method('getById')->willReturn($group);

        return new DisplayPrice($catalogHelper, $taxConfig, $priceCurrency, $storeManager, $groups);
    }
}
