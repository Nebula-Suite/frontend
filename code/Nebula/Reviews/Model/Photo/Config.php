<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Review photo settings, per store view.
 */
class Config
{
    public const XML_ENABLED = 'nebula_reviews/photos/enabled';
    public const XML_MAX_COUNT = 'nebula_reviews/photos/max_count';
    public const XML_MAX_SIZE_MB = 'nebula_reviews/photos/max_size_mb';
    public const XML_PRIVACY_TEXT = 'nebula_reviews/photos/privacy_text';
    public const DEFAULT_MAX_COUNT = 3;
    public const DEFAULT_MAX_SIZE_MB = 5;
    public const HARD_MAX_COUNT = 10;
    public const HARD_MAX_SIZE_MB = 20;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return int photos per review, 1 to HARD_MAX_COUNT
     */
    public function maxCount(?int $storeId = null): int
    {
        return $this->bounded(self::XML_MAX_COUNT, $storeId, self::DEFAULT_MAX_COUNT, self::HARD_MAX_COUNT);
    }

    /**
     * @param int|null $storeId
     * @return int megabytes per photo, 1 to HARD_MAX_SIZE_MB
     */
    public function maxSizeMb(?int $storeId = null): int
    {
        return $this->bounded(self::XML_MAX_SIZE_MB, $storeId, self::DEFAULT_MAX_SIZE_MB, self::HARD_MAX_SIZE_MB);
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function maxBytes(?int $storeId = null): int
    {
        return $this->maxSizeMb($storeId) * 1024 * 1024;
    }

    /**
     * @param int|null $storeId
     * @return string the shop's own privacy text, or '' for the built in one
     */
    public function privacyText(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PRIVACY_TEXT, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param string $path
     * @param int|null $storeId
     * @param int $default
     * @param int $max
     * @return int
     */
    private function bounded(string $path, ?int $storeId, int $default, int $max): int
    {
        $value = trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
        if (!ctype_digit($value) || (int) $value < 1) {
            return $default;
        }

        return min((int) $value, $max);
    }
}
