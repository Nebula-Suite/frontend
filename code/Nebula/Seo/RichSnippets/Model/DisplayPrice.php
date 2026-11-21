<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Directory\Model\PriceCurrency;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;

/**
 * A guest index price (base currency, tax as the catalog stores it) as the product page shows it:
 * tax per the store view's price display setting ("both" counts as including tax) and the store
 * view's display currency.
 *
 * Tax is calculated for a guest on the store's default tax address, never the session's customer, so
 * the result is the same for every visitor and safe in the full page cache.
 */
class DisplayPrice
{
    public function __construct(
        private readonly CatalogHelper $catalogHelper,
        private readonly TaxConfig $taxConfig,
        private readonly PriceCurrency $priceCurrency,
        private readonly StoreManagerInterface $storeManager,
        private readonly GroupRepositoryInterface $groupRepository
    ) {
    }

    /**
     * @param Product $product carries the tax class
     * @param float $basePrice guest index price in base currency
     * @param Store|null $store the store view to price for, the current one when null
     * @return float
     */
    public function amount(Product $product, float $basePrice, ?Store $store = null): float
    {
        /** @var Store $store */
        $store ??= $this->storeManager->getStore();
        $includingTax = $this->taxConfig->getPriceDisplayType($store) !== TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX;
        $guestTaxClass = (int) $this->groupRepository->getById(GroupInterface::NOT_LOGGED_IN_ID)->getTaxClassId();

        $taxed = (float) $this->catalogHelper->getTaxPrice(
            $product,
            $basePrice,
            $includingTax,
            false,
            false,
            $guestTaxClass,
            $store,
            null,
            false
        );

        return round($this->priceCurrency->convert($taxed, $store), 2);
    }

    /**
     * The currency code the page shows prices in.
     *
     * @param Store|null $store the store view, the current one when null
     * @return string
     */
    public function currency(?Store $store = null): string
    {
        /** @var Store $store */
        $store ??= $this->storeManager->getStore();

        return (string) $store->getCurrentCurrencyCode();
    }
}
