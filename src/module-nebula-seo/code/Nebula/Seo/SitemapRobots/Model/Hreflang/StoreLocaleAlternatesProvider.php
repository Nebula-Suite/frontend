<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Hreflang;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Config\Source\Scope;

/**
 * Default alternates, for a shop without Nebula Canonical & Hreflang: every active store view in
 * scope where the entity has a URL, coded from the store locale.
 *
 * Collisions follow the same rule as Pro's language graph: two store views with one hreflang code,
 * or two codes at one URL, keep a single entry; the current store wins (self reference), then the
 * x-default store, then the first one found.
 */
class StoreLocaleAlternatesProvider implements HreflangAlternatesProviderInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly HreflangCode $hreflangCode,
        private readonly EntityUrlResolver $urlResolver
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getAlternates(string $entityType, int $entityId, int $currentStoreId): array
    {
        $xDefaultStoreId = $this->xDefaultStoreId($currentStoreId);

        $byCode = [];
        foreach ($this->storesInScope($currentStoreId) as $storeId) {
            $code = $this->hreflangCode->forStore($storeId);
            $url = $code === '' ? null : $this->urlResolver->resolve($entityType, $entityId, $storeId);
            if ($url === null) {
                continue;
            }
            $entry = [
                'store_id' => $storeId,
                'hreflang_code' => $code,
                'url' => $url,
                'is_x_default' => $storeId === $xDefaultStoreId,
            ];
            if (!isset($byCode[$code]) || $this->prefer($entry, $byCode[$code], $currentStoreId)) {
                $byCode[$code] = $entry;
            }
        }

        $byUrl = [];
        foreach ($byCode as $entry) {
            $url = $entry['url'];
            $isXDefault = $entry['is_x_default'] || ($byUrl[$url]['is_x_default'] ?? false);
            if (!isset($byUrl[$url]) || $this->prefer($entry, $byUrl[$url], $currentStoreId)) {
                $byUrl[$url] = $entry;
            }
            $byUrl[$url]['is_x_default'] = $isXDefault;
        }

        $alternates = array_values($byUrl);
        foreach ($alternates as $entry) {
            if ($entry['store_id'] === $currentStoreId) {
                return $alternates;
            }
        }

        // No self reference means the entity has no URL here; a set without it is invalid.
        return [];
    }

    /**
     * @param array{store_id: int, is_x_default: bool} $candidate
     * @param array{store_id: int, is_x_default: bool} $current
     */
    private function prefer(array $candidate, array $current, int $currentStoreId): bool
    {
        if ($current['store_id'] === $currentStoreId) {
            return false;
        }
        if ($candidate['store_id'] === $currentStoreId) {
            return true;
        }

        return $candidate['is_x_default'] && !$current['is_x_default'];
    }

    private function xDefaultStoreId(int $currentStoreId): ?int
    {
        $configured = $this->config->getXDefaultStoreId($currentStoreId);
        if ($configured !== null) {
            return $configured;
        }

        $website = $this->storeManager->getWebsite($this->storeManager->getStore($currentStoreId)->getWebsiteId());
        $defaultStoreId = (int) $this->storeManager->getGroup($website->getDefaultGroupId())->getDefaultStoreId();

        return $defaultStoreId === 0 ? null : $defaultStoreId;
    }

    /**
     * Active store views eligible as alternates, the current one first.
     *
     * @return list<int>
     */
    private function storesInScope(int $currentStoreId): array
    {
        $global = $this->config->getHreflangScope($currentStoreId) === Scope::GLOBAL;
        $websiteId = (int) $this->storeManager->getStore($currentStoreId)->getWebsiteId();

        $ids = [$currentStoreId];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            if ($storeId === $currentStoreId || !$store->getIsActive()) {
                continue;
            }
            if ($global || (int) $store->getWebsiteId() === $websiteId) {
                $ids[] = $storeId;
            }
        }

        return $ids;
    }
}
