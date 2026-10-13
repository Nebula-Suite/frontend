<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\Escaper;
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
        private readonly StoreManagerInterface $storeManager,
        private readonly Escaper $escaper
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

    /**
     * The banner sentence with its policy link. The translation carries the anchor so a language
     * can place the link where its grammar wants it; only that one tag survives escaping. With no
     * privacy URL configured the anchor is dropped and its text stays.
     */
    public function getNoticeHtml(): string
    {
        $url = $this->config->getPrivacyUrl();
        $text = (string) __(
            'We use our own cookies as well as third-party cookies on our websites to enhance your '
            . 'experience, analyze our traffic, and for security and marketing. Select "Accept All" to '
            . 'allow them to be used. Read our <a href="%1" class="%2">Cookie Policy</a>.',
            $url,
            'nebula-cookie-consent__link'
        );
        if ($url === '') {
            $text = (string) preg_replace('#<a\b[^>]*>(.*?)</a>#s', '$1', $text);
        }

        return $this->escaper->escapeHtml($text, ['a']);
    }
}
