<?php

declare(strict_types=1);

namespace Nebula\Checkout\Plugin;

use Magento\Checkout\Block\Onepage;
use Nebula\Checkout\Model\Config;

/**
 * When the native checkout is active, blank Magento's stock KnockoutJS checkout
 * root so it can't render alongside the native one — the per-store rollout
 * fallback path.
 *
 * On the Nebula Storefront theme this plugin never runs: the layout strip already drops
 * `checkout.root`, so the block does not exist. It matters on a stock/Luma-family
 * theme where the KO checkout is present: active → this blanks it (native takes
 * over); inactive → it renders normally (stock checkout, the safe fallback).
 * Returning '' before proceed() also skips the expensive jsLayout render.
 */
class DisableKnockoutCheckout
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    public function aroundToHtml(Onepage $subject, callable $proceed): string
    {
        return $this->config->isActive() ? '' : $proceed();
    }
}
