<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\CookieConsent\Model\Config;

/**
 * Feeds the consent JSON island. The island is read by the module's script, which keeps the
 * page free of inline script.
 */
class Consent implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * @return array{enabled: bool, privacyUrl: string, policyVersion: int, lifetimeDays: int}
     */
    public function getConfig(): array
    {
        return [
            'enabled' => $this->config->isEnabled(),
            'privacyUrl' => $this->config->getPrivacyUrl(),
            'policyVersion' => $this->config->getPolicyVersion(),
            'lifetimeDays' => $this->config->getLifetimeDays(),
        ];
    }

    public function getConfigJson(): string
    {
        return (string) json_encode($this->getConfig(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
