<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Formats monetary amounts in the active store currency. Returns a plain
 * formatted string (no price-container markup), for templates that render raw
 * float amounts (line totals, summary).
 */
class Price implements ArgumentInterface
{
    public function __construct(
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    public function format(float $amount): string
    {
        return $this->priceCurrency->format($amount, false);
    }
}
