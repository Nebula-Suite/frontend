<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Public URL of the store logo for the Organization node. Magento stores `design/header/logo_src` relative
 * to `pub/media/logo/` ("default/logo.png"); joining it onto `media/` only (as Siteation StoreInfoLogo
 * does) gives a URL that 404s. A value that already carries the `logo/` folder is left as it is. Without
 * an uploaded logo the theme's `images/logo.svg` is used, as the header does.
 */
class LogoUrl
{
    private const CONFIG_PATH = 'design/header/logo_src';
    private const FOLDER = 'logo/';
    private const THEME_LOGO = 'images/logo.svg';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly AssetRepository $assetRepository,
        private readonly RequestInterface $request
    ) {
    }

    public function get(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::CONFIG_PATH, ScopeInterface::SCOPE_STORE);
        if (trim($value, '/ ') === '') {
            return $this->assetRepository->getUrlWithParams(
                self::THEME_LOGO,
                ['_secure' => $this->request->isSecure()]
            );
        }

        $mediaBase = (string) $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        return self::fromConfigValue($mediaBase, $value);
    }

    public static function fromConfigValue(string $mediaBaseUrl, string $value): string
    {
        $value = ltrim(trim($value), '/');
        if (!str_starts_with($value, self::FOLDER)) {
            $value = self::FOLDER . $value;
        }

        return rtrim($mediaBaseUrl, '/') . '/' . $value;
    }
}
