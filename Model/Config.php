<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Store-scoped settings of the consent banner. Off by default: installing the package changes
 * nothing until a merchant turns it on.
 */
class Config
{
    public const XML_PATH_ENABLED = 'nebula_cookie_consent/general/enabled';
    public const XML_PATH_PRIVACY_URL = 'nebula_cookie_consent/general/privacy_url';
    public const XML_PATH_POLICY_VERSION = 'nebula_cookie_consent/general/policy_version';
    public const XML_PATH_LIFETIME = 'nebula_cookie_consent/general/lifetime';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getPrivacyUrl(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_PRIVACY_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /** Starts at 1; a higher number than the visitor's stored one asks again. */
    public function getPolicyVersion(?int $storeId = null): int
    {
        return max(1, (int) $this->scopeConfig->getValue(
            self::XML_PATH_POLICY_VERSION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /** Days a stored choice stays valid. */
    public function getLifetimeDays(?int $storeId = null): int
    {
        return max(1, (int) $this->scopeConfig->getValue(
            self::XML_PATH_LIFETIME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }
}
