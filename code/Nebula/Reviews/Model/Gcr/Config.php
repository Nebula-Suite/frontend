<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Gcr;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Reviews\Model\Config\Source\GcrLanguage;
use Nebula\Reviews\Model\Config\Source\GcrPosition;

/**
 * Google Customer Reviews settings, per store view.
 */
class Config
{
    public const XML_ENABLED = 'nebula_reviews/gcr/enabled';
    public const XML_MERCHANT_ID = 'nebula_reviews/gcr/merchant_id';
    public const XML_LANGUAGE = 'nebula_reviews/gcr/language';
    public const XML_POSITION = 'nebula_reviews/gcr/position';
    public const XML_DELIVERY_DAYS = 'nebula_reviews/gcr/delivery_days';
    public const XML_LOCALE = 'general/locale/code';
    public const DEFAULT_DELIVERY_DAYS = 5;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int $storeId
     * @return int|null the Merchant Center id when the opt-in is on and the id is set, otherwise null
     */
    public function merchantId(int $storeId): ?int
    {
        if (!$this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $storeId)) {
            return null;
        }
        $value = trim((string) $this->scopeConfig->getValue(self::XML_MERCHANT_ID, ScopeInterface::SCOPE_STORE, $storeId));

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * The survey language: the setting, or else the store locale mapped to a code Google supports.
     *
     * @param int $storeId
     * @return string
     */
    public function language(int $storeId): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_LANGUAGE, ScopeInterface::SCOPE_STORE, $storeId);
        if (in_array($value, GcrLanguage::CODES, true)) {
            return $value;
        }

        return GcrLanguage::fromLocale(
            (string) $this->scopeConfig->getValue(self::XML_LOCALE, ScopeInterface::SCOPE_STORE, $storeId)
        );
    }

    /**
     * @param int $storeId
     * @return string one of GcrPosition::STYLES
     */
    public function position(int $storeId): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_POSITION, ScopeInterface::SCOPE_STORE, $storeId);

        return in_array($value, GcrPosition::STYLES, true) ? $value : GcrPosition::DEFAULT;
    }

    /**
     * @param int $storeId
     * @return int days after the order date Google may send the survey
     */
    public function deliveryDays(int $storeId): int
    {
        $value = $this->scopeConfig->getValue(self::XML_DELIVERY_DAYS, ScopeInterface::SCOPE_STORE, $storeId);

        return is_numeric($value) ? max(0, (int) $value) : self::DEFAULT_DELIVERY_DAYS;
    }
}
