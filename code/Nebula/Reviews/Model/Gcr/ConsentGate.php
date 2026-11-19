<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Gcr;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\ScopeInterface;

/**
 * Whether the opt-in has to wait for cookie consent. Soft dependency on
 * nebula/magento2-cookie-consent: its config path is read by name, its classes are never loaded.
 */
class ConsentGate
{
    public const MODULE = 'Nebula_CookieConsent';
    public const XML_CONSENT_ENABLED = 'nebula_cookie_consent/general/enabled';
    /** Google receives the order email and a survey is sent on its behalf, so Marketing. */
    public const CATEGORY = 'marketing';

    /**
     * @param ModuleManager $moduleManager
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Only while the consent module runs on the store view: otherwise no script would ever
     * activate the gated tag and the opt-in would never show.
     *
     * @param int $storeId
     * @return bool
     */
    public function isGated(int $storeId): bool
    {
        return $this->moduleManager->isEnabled(self::MODULE)
            && $this->scopeConfig->isSetFlag(self::XML_CONSENT_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
