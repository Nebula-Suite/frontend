<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Hreflang;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;

/**
 * Adds the rel="alternate" hreflang links for the current product, category or CMS page to the
 * head, from the same provider the sitemap uses.
 */
class HeadAlternates
{
    public const CONTENT_TYPE = 'alternate';

    private bool $applied = false;

    public function __construct(
        private readonly Config $config,
        private readonly ProHreflang $pro,
        private readonly CurrentEntity $currentEntity,
        private readonly SelfCanonicalRule $selfCanonicalRule,
        private readonly HreflangAlternatesProviderInterface $provider,
        private readonly StoreManagerInterface $storeManager,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * @param PageConfig $pageConfig
     * @return void
     */
    public function apply(PageConfig $pageConfig): void
    {
        if ($this->applied) {
            return;
        }
        $this->applied = true;

        $storeId = (int) $this->storeManager->getStore()->getId();
        $entity = $this->currentEntity->get();
        if ($entity === null || !$this->config->isEnabled($storeId) || $this->pro->isActive($storeId)) {
            return;
        }
        $query = (array) $this->request->getQueryValue();
        $selfOnly = $this->config->isHreflangSelfCanonicalOnly($storeId);
        if ($selfOnly && !$this->selfCanonicalRule->isSelfCanonical($query, $storeId)) {
            return;
        }

        $alternates = $this->provider->getAlternates($entity[0], $entity[1], $storeId);
        if (count($alternates) < 2) {
            return;
        }

        $xDefault = null;
        foreach ($alternates as $alternate) {
            $this->add($pageConfig, $alternate['hreflang_code'], $alternate['url']);
            if ($alternate['is_x_default']) {
                $xDefault = $alternate['url'];
            }
        }
        if ($xDefault !== null) {
            $this->add($pageConfig, 'x-default', $xDefault);
        }
    }

    /**
     * The asset name carries the code: x-default repeats a URL, and a name defaults to the URL.
     *
     * @param PageConfig $pageConfig
     * @param string $hreflang
     * @param string $url
     * @return void
     */
    private function add(PageConfig $pageConfig, string $hreflang, string $url): void
    {
        $pageConfig->addRemotePageAsset(
            $url,
            self::CONTENT_TYPE,
            ['attributes' => ['rel' => 'alternate', 'hreflang' => $hreflang]],
            'nebula_seo_hreflang_' . $hreflang
        );
    }
}
