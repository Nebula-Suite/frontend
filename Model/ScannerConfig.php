<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Settings of the cookie scanner, which lets browsers report cookie names the cookie list does
 * not declare yet.
 */
class ScannerConfig
{
    public const PATH_ENABLED = 'nebula_cookie_consent/scanner/enabled';
    public const REPORT_ROUTE = 'nebula_consent/scanner/report';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlInterface $url,
        private readonly StoreManagerInterface $storeManager,
        private readonly UnknownCookies $unknownCookies
    ) {
    }

    /**
     * @param int|null $storeId null for the current store view
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * The `scan` object of the tags island: where to report, and the names to leave out.
     *
     * @return array{endpoint: string, known: list<string>}
     */
    public function getFrontendData(): array
    {
        return [
            'endpoint' => $this->url->getUrl(self::REPORT_ROUTE),
            'known' => $this->unknownCookies->knownNames((int) $this->storeManager->getStore()->getId()),
        ];
    }
}
