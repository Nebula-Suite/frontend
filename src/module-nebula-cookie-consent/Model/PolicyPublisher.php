<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\ResourceModel\PolicyVersion;
use Nebula\CookieConsent\ViewModel\Consent;

/**
 * Publishes the banner texts of the store views that changed: it records what the storefront shows,
 * raises that store view's policy version and so asks its visitors again. The consent log already
 * stores the version a visitor answered, so the history row is the text behind that number.
 */
class PolicyPublisher
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly Consent $consent,
        private readonly Config $config,
        private readonly WriterInterface $configWriter,
        private readonly TypeListInterface $cacheTypeList,
        private readonly PolicyVersion $history
    ) {
    }

    /**
     * The texts a visitor of the store view sees, with the translated defaults filled in.
     *
     * @return array<string, mixed>
     */
    public function snapshot(int $storeId): array
    {
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            return [
                'privacy_url' => $this->config->getPrivacyUrl($storeId),
                'notice' => $this->consent->getNoticeHtml(),
                'dialog_intro' => $this->consent->getDialogIntro(),
                'categories' => $this->consent->getCategories(),
                'cookies' => $this->consent->getCookies(),
            ];
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /**
     * Publishes every store view where the module is on and the texts differ from the last
     * published version (a store view with no history always counts as changed).
     *
     * @return array<int, int> new policy version by store id
     */
    public function publishChanged(): array
    {
        $published = [];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            if (!$this->config->isEnabled($storeId)) {
                continue;
            }
            $version = $this->publish($storeId);
            if ($version !== null) {
                $published[$storeId] = $version;
            }
        }
        if ($published) {
            $this->cacheTypeList->cleanType('config');
            $this->cacheTypeList->invalidate('full_page');
        }

        return $published;
    }

    /** @return int|null the new version, or null when the texts did not change */
    private function publish(int $storeId): ?int
    {
        $content = $this->snapshot($storeId);
        $json = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = hash('sha256', $json);
        $latest = $this->history->getLatest($storeId);
        if ($latest !== null && $latest['content_hash'] === $hash) {
            return null;
        }

        $version = max($this->config->getPolicyVersion($storeId), $latest['policy_version'] ?? 0) + 1;
        $this->history->atomic(function () use ($storeId, $version, $hash, $content, $json): void {
            $this->history->addVersion($storeId, $version, $hash, (string) $content['notice'], $json);
            $this->configWriter->save(Config::XML_PATH_POLICY_VERSION, (string) $version, ScopeInterface::SCOPE_STORES, $storeId);
        });

        return $version;
    }
}
