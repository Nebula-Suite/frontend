<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Native checkout configuration (store-scoped).
 *
 * The `active` flag is the per-store rollout toggle: when on, this module's
 * native Alpine checkout takes over /checkout; when off, the store falls back to
 * Magento's stock checkout (on themes where it still exists — see
 * DisableKnockoutCheckout / the module README on the layout strip caveat).
 */
class Config
{
    public const XML_PATH_ACTIVE = 'nebula_checkout/general/active';
    public const XML_PATH_SKIN = 'nebula_checkout/general/skin';
    public const XML_PATH_LOGO = 'nebula_checkout/general/logo';
    public const XML_PATH_SHOW_BACK_LINK = 'nebula_checkout/general/show_back_link';
    public const XML_PATH_MARKETING_STYLE = 'nebula_checkout/marketing/style';
    public const XML_PATH_SUCCESS_ACTIVE = 'nebula_checkout/success/active';
    public const DEFAULT_SKIN = 'default';
    public const DEFAULT_MARKETING_STYLE = 'minimal';

    /** Core theme-logo config, reused as the checkout-logo fallback. */
    private const XML_PATH_HEADER_LOGO_SRC = 'design/header/logo_src';
    private const XML_PATH_HEADER_LOGO_ALT = 'design/header/logo_alt';
    private const XML_PATH_STORE_NAME = 'general/store_information/name';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /** The selected checkout skin code (store-scoped); defaults to 'default'. */
    public function getSkin(?int $storeId = null): string
    {
        return (string) ($this->scopeConfig->getValue(
            self::XML_PATH_SKIN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: self::DEFAULT_SKIN);
    }

    /**
     * Checkout-specific logo file name (stored under pub/media/siteation/checkout/),
     * or '' when unset — the caller then falls back to the theme logo. The Block
     * turns this into a URL; keeping the raw value here keeps media-URL building
     * (a view concern) out of the config model.
     */
    public function getCheckoutLogo(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_LOGO,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * The storefront theme logo (design/header/logo_src, relative to pub/media/logo/),
     * or '' — reused as the checkout-logo fallback so the checkout shows the same
     * brand mark without a second upload.
     */
    public function getHeaderLogoSrc(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_HEADER_LOGO_SRC,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /** Alt text for the checkout logo: the theme logo alt, else the store name, else ''. */
    public function getLogoAlt(?int $storeId = null): string
    {
        $alt = (string) $this->scopeConfig->getValue(
            self::XML_PATH_HEADER_LOGO_ALT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $alt !== '' ? $alt : (string) $this->scopeConfig->getValue(
            self::XML_PATH_STORE_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /** Whether the checkout top bar shows a back-to-shop link (defaults to on). */
    public function isBackLinkEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SHOW_BACK_LINK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Whether the checkout's own designed order-success page is used (default on).
     * When off, the store's theme default success page renders instead.
     */
    public function isNativeSuccess(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SUCCESS_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /** The selected marketing style preset code (store-scoped); defaults to 'minimal'. */
    public function getMarketingStyle(?int $storeId = null): string
    {
        return (string) ($this->scopeConfig->getValue(
            self::XML_PATH_MARKETING_STYLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: self::DEFAULT_MARKETING_STYLE);
    }

    /**
     * CMS block id configured for a checkout marketing zone (banner / aside / footer),
     * or '' when none — the zone then renders nothing from the CMS slot. Zone content
     * is a store-config choice so it works with no template change.
     */
    public function getMarketingCmsBlock(string $zone, ?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            'nebula_checkout/marketing/' . $zone . '_cms_block',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
