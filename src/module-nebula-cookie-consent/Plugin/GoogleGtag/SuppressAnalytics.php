<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Plugin\GoogleGtag;

use Nebula\CookieConsent\Model\Config;

/**
 * Magento_GoogleGtag renders its Analytics tag through `ga.phtml`, which prints nothing when
 * `getAnalyticsData()` is empty. While the consent module is enabled the tag is the consent
 * script's to load, after the visitor allows it, so the core block stays silent. The page is
 * cached for everyone, so the server cannot decide this per visitor.
 *
 * Declared in etc/di.xml against `Magento\GoogleGtag\Block\Ga`; inert when that module is absent.
 */
class SuppressAnalytics
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @param object $subject
     * @param bool|string $result
     * @return bool|string
     */
    public function afterGetAnalyticsData($subject, $result)
    {
        return $this->config->isEnabled() ? false : $result;
    }
}
