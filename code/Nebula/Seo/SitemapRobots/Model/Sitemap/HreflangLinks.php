<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Sitemap;

use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * The `xhtml:link` alternates for one sitemap `<url>`, from the hreflang seam.
 *
 * Same output rule as the page head of Nebula Canonical & Hreflang, so the two agree: nothing
 * when fewer than two alternates exist (hreflang needs at least two language URLs), else one
 * link per alternate plus an x-default link to the x-default entry's URL.
 *
 * Landing pages ask $landingPageProvider, the same one their page head asks
 * (Model\Hreflang\LandingPageHeadAlternates). Pro's language graph has no landing pages, so
 * di.xml keeps the store locale provider there even when a bridge replaces the seam.
 */
class HreflangLinks
{
    public const XHTML_NAMESPACE = 'http://www.w3.org/1999/xhtml';

    public function __construct(
        private readonly Config $config,
        private readonly EntityIndex $index,
        private readonly Provider $provider,
        private readonly PageResource $pageResource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Escaper $escaper,
        private readonly Provider $landingPageProvider
    ) {
    }

    public function isEnabled(int $storeId): bool
    {
        return $this->config->isEnabled($storeId);
    }

    /**
     * @param string $url The sitemap item URL as core passes it to the row: a path relative to the
     *                    store's link base URL, '' for the store root.
     */
    public function render(int $storeId, string $url): string
    {
        $entity = $url === '' ? $this->homePage($storeId) : $this->index->find($storeId, $url);
        if ($entity === null) {
            return '';
        }

        $provider = $entity[0] === Provider::ENTITY_LANDING_PAGE ? $this->landingPageProvider : $this->provider;
        $alternates = $provider->getAlternates($entity[0], $entity[1], $storeId);
        if (count($alternates) < 2) {
            return '';
        }

        $links = '';
        $xDefault = null;
        foreach ($alternates as $alternate) {
            $links .= $this->link($alternate['hreflang_code'], $alternate['url']);
            if ($alternate['is_x_default']) {
                $xDefault = $alternate['url'];
            }
        }
        if ($xDefault !== null) {
            $links .= $this->link('x-default', $xDefault);
        }

        return $links;
    }

    private function link(string $hreflang, string $href): string
    {
        return '<xhtml:link rel="alternate" hreflang="' . $this->escaper->escapeHtmlAttr($hreflang)
            . '" href="' . $this->escaper->escapeUrl($href) . '"/>';
    }

    /**
     * The store root is core's StoreUrl item; it stands for the store's CMS home page.
     *
     * @return array{string, int}|null
     */
    private function homePage(int $storeId): ?array
    {
        $home = (string) $this->scopeConfig->getValue(
            'web/default/cms_home_page',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        // The value may hold "identifier|id" when two pages share an identifier.
        $identifier = explode('|', $home)[0];
        $pageId = $identifier === '' ? false : $this->pageResource->checkIdentifier($identifier, $storeId);

        return $pageId ? [Provider::ENTITY_CMS_PAGE, (int) $pageId] : null;
    }
}
