<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Plugin\GoogleGtag;

use Nebula\CookieConsent\Model\Config;

/**
 * Same gate as {@see SuppressAnalytics} for the Google Ads tag: both Adwords templates print
 * only when the view model says the tag is configurable and active.
 *
 * Declared in etc/di.xml against `Magento\GoogleGtag\ViewModel\Adwords`.
 */
class SuppressAdwords
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @param object $subject
     */
    public function afterIsGoogleAdwordsActive($subject, bool $result): bool
    {
        return $this->config->isEnabled() ? false : $result;
    }

    /**
     * @param object $subject
     */
    public function afterIsGoogleAdwordsConfigurable($subject, bool $result): bool
    {
        return $this->config->isEnabled() ? false : $result;
    }
}
