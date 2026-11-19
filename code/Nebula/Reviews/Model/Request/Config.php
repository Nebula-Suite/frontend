<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Review request settings, per store view.
 */
class Config
{
    public const XML_ENABLED = 'nebula_reviews/request/enabled';
    public const XML_CONSENT = 'nebula_reviews/request/consent';
    public const XML_DELAY_DAYS = 'nebula_reviews/request/delay_days';
    public const XML_TEMPLATE = 'nebula_reviews/request/template';
    public const XML_IDENTITY = 'nebula_reviews/request/identity';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int $storeId
     * @return bool whether shipments queue a request
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int $storeId
     * @return bool whether the store may mail requests: enabled and the consent setting on
     */
    public function maySend(int $storeId): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::XML_CONSENT, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int $storeId
     * @return int
     */
    public function delayDays(int $storeId): int
    {
        $value = $this->scopeConfig->getValue(self::XML_DELAY_DAYS, ScopeInterface::SCOPE_STORE, $storeId);

        return is_numeric($value) ? max(0, (int) $value) : DueDate::DEFAULT_DAYS;
    }

    /**
     * @param int $storeId
     * @return string email template id or identifier
     */
    public function template(int $storeId): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_TEMPLATE, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int $storeId
     * @return string sender identity code, such as general
     */
    public function identity(int $storeId): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_IDENTITY, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
