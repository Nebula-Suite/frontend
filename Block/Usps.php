<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\ScopeInterface;
use Siteation\StoreInfoUsps\ViewModel\StoreInfoUsps;

/**
 * USP / value strip for the checkout `checkout.footer` zone.
 *
 * Reuses the merchant's Siteation StoreInfo USPs (icon + text rows, configured
 * once for the whole store) — the checkout shows the rows from a configurable
 * location (default `footer`). The USP icons come from the StoreInfo USPs module's
 * own SVG sprite, so this renders with no Hyvä/theme dependency.
 */
class Usps extends Template
{
    private const XML_PATH_LOCATION = 'nebula_checkout/marketing/usp_location';
    private const SPRITE = 'Siteation_StoreInfoUsps::images/usps.svg';

    /** @param array<string, mixed> $data */
    public function __construct(
        Context $context,
        private readonly StoreInfoUsps $storeUsps,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * USP rows for the configured location.
     *
     * @return array<int,array{icon_name?:string,content?:string}>
     */
    public function getUsps(): array
    {
        $location = (string) $this->_scopeConfig->getValue(
            self::XML_PATH_LOCATION,
            ScopeInterface::SCOPE_STORE
        ) ?: 'footer';

        return $this->storeUsps->getStoreUsps($location);
    }

    /** Absolute URL of the USP icon sprite (for `<use href="…#icon">`). */
    public function getSpriteUrl(): string
    {
        return $this->getViewFileUrl(self::SPRITE);
    }
}
