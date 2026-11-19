<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\ScannerConfig;
use Nebula\CookieConsent\Model\SuccessOrders;

/**
 * The Google tag settings Magento_GoogleGtag holds, handed to the consent script as data. While
 * the module is enabled the core templates print nothing (Plugin\GoogleGtag\*) and the script
 * loads the tags after consent. Reads Magento's own config paths and takes the order of a success
 * page from Model\SuccessOrders, so it needs no dependency on Magento_GoogleGtag and is empty
 * without it.
 */
class Tags implements ArgumentInterface
{
    private const PATH_GA_ACTIVE = 'google/gtag/analytics4/active';
    private const PATH_GA_ID = 'google/gtag/analytics4/measurement_id';
    private const PATH_ADS_ACTIVE = 'google/gtag/adwords/active';
    private const PATH_ADS_ID = 'google/gtag/adwords/conversion_id';
    private const PATH_ADS_LABEL = 'google/gtag/adwords/conversion_label';
    private const SUCCESS_ACTIONS = ['checkout_onepage_success', 'multishipping_checkout_success'];

    public function __construct(
        private readonly Config $config,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SuccessOrders $successOrders,
        private readonly RequestInterface $request,
        private readonly ?ScannerConfig $scannerConfig = null
    ) {
    }

    /**
     * `scan` (the cookie scanner's endpoint and known names) is present only while the scanner is on.
     *
     * @return array{regions: string[], ga: ?array{id: string, orders: ?array<string, mixed>},
     *     ads: ?array{id: string, label: string, conversion: bool},
     *     scan?: array{endpoint: string, known: list<string>}}
     */
    public function getTags(): array
    {
        $tags = [
            'regions' => $this->config->getRegions(),
            'ga' => $this->analytics(),
            'ads' => $this->ads(),
        ];
        if ($this->scannerConfig?->isEnabled()) {
            $tags['scan'] = $this->scannerConfig->getFrontendData();
        }

        return $tags;
    }

    public function getTagsJson(): string
    {
        return (string) json_encode($this->getTags(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * @return ?array{id: string, orders: ?array<string, mixed>}
     */
    private function analytics(): ?array
    {
        $id = trim((string) $this->value(self::PATH_GA_ID));
        if (!$this->flag(self::PATH_GA_ACTIVE) || $id === '') {
            return null;
        }

        return ['id' => $id, 'orders' => $this->successOrders->getTrackingData()];
    }

    /**
     * @return ?array{id: string, label: string, conversion: bool}
     */
    private function ads(): ?array
    {
        $id = trim((string) $this->value(self::PATH_ADS_ID));
        if (!$this->flag(self::PATH_ADS_ACTIVE) || $id === '') {
            return null;
        }

        // Core fires the conversion on the order success page only (checkout_onepage_success.xml).
        $label = trim((string) $this->value(self::PATH_ADS_LABEL));

        return [
            'id' => $id,
            'label' => $label,
            'conversion' => $label !== '' && $this->isSuccessPage(),
        ];
    }

    private function isSuccessPage(): bool
    {
        return method_exists($this->request, 'getFullActionName')
            && in_array($this->request->getFullActionName(), self::SUCCESS_ACTIONS, true);
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE);
    }

    private function value(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }
}
