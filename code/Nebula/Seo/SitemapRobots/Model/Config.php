<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config\Source\Scope;

/**
 * Typed reader for Stores > Configuration > Nebula > Sitemap & Robots.
 */
class Config
{
    private const XML_ENABLED = 'nebula_sitemap_robots/general/enabled';
    private const XML_HREFLANG_SCOPE = 'nebula_sitemap_robots/hreflang/scope';
    private const XML_X_DEFAULT_STORE = 'nebula_sitemap_robots/hreflang/x_default_store';
    private const XML_HTML_SITEMAP_ENABLED = 'nebula_sitemap_robots/html_sitemap/enabled';
    private const XML_HTML_SITEMAP_URL_KEY = 'nebula_sitemap_robots/html_sitemap/url_key';
    private const XML_HTML_SITEMAP_DEPTH = 'nebula_sitemap_robots/html_sitemap/category_depth';
    private const XML_ROBOTS_DEFAULT = [
        RobotsMetaResolverInterface::ENTITY_PRODUCT => 'nebula_sitemap_robots/robots_meta/product',
        RobotsMetaResolverInterface::ENTITY_CATEGORY => 'nebula_sitemap_robots/robots_meta/category',
        RobotsMetaResolverInterface::ENTITY_CMS_PAGE => 'nebula_sitemap_robots/robots_meta/cms_page',
    ];
    private const XML_ROBOTS_AI = 'nebula_sitemap_robots/robots_txt/block_ai_crawlers';
    private const XML_ROBOTS_PRIVATE = 'nebula_sitemap_robots/robots_txt/disallow_private';
    private const XML_ROBOTS_FILTER_PARAMS = 'nebula_sitemap_robots/robots_txt/filter_params';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function isEnabledForWebsite(int $websiteId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    public function isAiCrawlersBlocked(int $websiteId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ROBOTS_AI, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    public function isPrivateUrlsDisallowed(int $websiteId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ROBOTS_PRIVATE, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    /**
     * Query parameters the private URLs preset disallows, from a comma or newline separated value.
     * Anything that isn't a plain parameter name is dropped, so a typo can't widen a Disallow line.
     *
     * @return list<string>
     */
    public function getFilterParams(int $websiteId): array
    {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_ROBOTS_FILTER_PARAMS,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );
        $params = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $params,
            static fn (string $param): bool => preg_match('/^[A-Za-z0-9_\-]+$/', $param) === 1
        )));
    }

    public function getHreflangScope(int $storeId): string
    {
        $scope = (string) $this->scopeConfig->getValue(
            self::XML_HREFLANG_SCOPE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $scope === Scope::GLOBAL ? Scope::GLOBAL : Scope::WEBSITE;
    }

    /**
     * The configured x-default store view, or null to use the website's default store view.
     */
    public function getXDefaultStoreId(int $storeId): ?int
    {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_X_DEFAULT_STORE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $value === '' ? null : (int) $value;
    }

    /**
     * The HTML sitemap page is on only with both the master switch and its own switch.
     */
    public function isHtmlSitemapEnabled(?int $storeId = null): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::XML_HTML_SITEMAP_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * The page path without slashes, or '' when none is set.
     */
    public function getHtmlSitemapUrlKey(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_HTML_SITEMAP_URL_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ), " /");
    }

    public function getHtmlSitemapCategoryDepth(?int $storeId = null): int
    {
        return max(0, (int) $this->scopeConfig->getValue(
            self::XML_HTML_SITEMAP_DEPTH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * The robots default for one page type, or null to keep the store default.
     *
     * @param string $entityType One of the RobotsMetaResolverInterface::ENTITY_* constants.
     */
    public function getDefaultRobots(string $entityType, int $storeId): ?string
    {
        $path = self::XML_ROBOTS_DEFAULT[$entityType] ?? null;
        if ($path === null) {
            return null;
        }
        $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return $value === '' ? null : $value;
    }
}
