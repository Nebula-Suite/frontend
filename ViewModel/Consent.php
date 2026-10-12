<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;

/**
 * Feeds the consent JSON island. The island is read by the module's script, which keeps the
 * page free of inline script.
 */
class Consent implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The website id and Magento's cookie lifetime let the script keep writing the core
     * `user_allowed_save_cookie` (merged per website id) the way Magento's own notice does.
     *
     * @return array{enabled: bool, privacyUrl: string, policyVersion: int, lifetimeDays: int,
     *     websiteId: int, coreCookieLifetime: int}
     */
    public function getConfig(): array
    {
        return [
            'enabled' => $this->config->isEnabled(),
            'privacyUrl' => $this->config->getPrivacyUrl(),
            'policyVersion' => $this->config->getPolicyVersion(),
            'lifetimeDays' => $this->config->getLifetimeDays(),
            'websiteId' => (int) $this->storeManager->getStore()->getWebsiteId(),
            'coreCookieLifetime' => $this->config->getCoreCookieLifetime(),
        ];
    }

    public function getConfigJson(): string
    {
        return (string) json_encode($this->getConfig(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
