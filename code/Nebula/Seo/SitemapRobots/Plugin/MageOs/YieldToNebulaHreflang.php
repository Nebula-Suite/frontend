<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\MageOs;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Canonical\Model\Hreflang\ProHreflang;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * Mage-OS ships MageOS_Seo enabled, with its own head hreflang and its own sitemap generator. Where
 * Nebula SEO prints hreflang for a store view, MageOS_Seo stands down there, so a page carries one
 * set of alternates and core's generator (Nebula's Sitemap model) writes the sitemap. The subject
 * is untyped because MageOS_Seo only exists on Mage-OS.
 */
class YieldToNebulaHreflang
{
    public function __construct(
        private readonly Config $config,
        private readonly ProHreflang $pro,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * MageOS_Seo head hreflang (and its resolvers) is off where Nebula prints head hreflang.
     *
     * @param object $subject MageOS\Seo\Model\Config
     * @param bool $result
     * @param int|string|null $storeId
     * @return bool
     */
    public function afterIsHreflangEnabled(object $subject, bool $result, int|string|null $storeId = null): bool
    {
        if (!$result) {
            return false;
        }
        $storeId = $this->resolveStoreId($storeId);

        return !$this->config->isEnabled($storeId) && !$this->pro->isActive($storeId);
    }

    /**
     * MageOS_Seo's sitemap generator is off where Nebula writes sitemap alternates.
     *
     * @param object $subject MageOS\Seo\Model\Config
     * @param bool $result
     * @param int $storeId
     * @return bool
     */
    public function afterIsSitemapGeneratorEnabled(object $subject, bool $result, int $storeId): bool
    {
        return $result && !$this->config->isEnabled($storeId);
    }

    /**
     * @param int|string|null $storeId
     * @return int
     */
    private function resolveStoreId(int|string|null $storeId): int
    {
        return $storeId === null || $storeId === ''
            ? (int) $this->storeManager->getStore()->getId()
            : (int) $this->storeManager->getStore($storeId)->getId();
    }
}
