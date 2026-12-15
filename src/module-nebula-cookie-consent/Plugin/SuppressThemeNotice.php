<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Plugin;

use Magento\Cookie\Block\Html\Notices;
use Nebula\CookieConsent\Model\Config;

/**
 * The handover (decision 2): while this module is on for the store, its banner is the only
 * notice, so Magento's cookie notice block renders nothing. Any theme's template for that block
 * is left alone and comes back as soon as the module is switched off or removed, so the theme
 * needs no knowledge of this module.
 */
class SuppressThemeNotice
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    public function afterToHtml(Notices $subject, string $result): string
    {
        return $this->config->isEnabled() ? '' : $result;
    }
}
