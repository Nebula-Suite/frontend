<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config\Source\AiBotPolicy;
use Nebula\Seo\SitemapRobots\Model\Config\Source\Scope;

/**
 * Typed reader for Stores > Configuration > Nebula > Sitemap & Robots.
 */
class Config
{
    private const XML_ENABLED = 'nebula_sitemap_robots/general/enabled';
    private const XML_HREFLANG_SCOPE = 'nebula_sitemap_robots/hreflang/scope';
    private const XML_X_DEFAULT_STORE = 'nebula_sitemap_robots/hreflang/x_default_store';
    private const XML_HREFLANG_SELF_CANONICAL_ONLY = 'nebula_sitemap_robots/hreflang/self_canonical_only';
    private const XML_HTML_SITEMAP_ENABLED = 'nebula_sitemap_robots/html_sitemap/enabled';
    private const XML_HTML_SITEMAP_URL_KEY = 'nebula_sitemap_robots/html_sitemap/url_key';
    private const XML_HTML_SITEMAP_DEPTH = 'nebula_sitemap_robots/html_sitemap/category_depth';
    private const XML_LLMS_TXT_ENABLED = 'nebula_sitemap_robots/llms_txt/enabled';
    private const XML_LLMS_TXT_SUMMARY = 'nebula_sitemap_robots/llms_txt/summary';
    private const XML_LLMS_TXT_PAGES = 'nebula_sitemap_robots/llms_txt/pages';
    private const XML_ARD_ENABLED = 'nebula_sitemap_robots/ard/enabled';
    private const XML_ARD_QUERIES = 'nebula_sitemap_robots/ard/queries';
    private const XML_ROBOTS_DEFAULT = [
        RobotsMetaResolverInterface::ENTITY_PRODUCT => 'nebula_sitemap_robots/robots_meta/product',
        RobotsMetaResolverInterface::ENTITY_CATEGORY => 'nebula_sitemap_robots/robots_meta/category',
        RobotsMetaResolverInterface::ENTITY_CMS_PAGE => 'nebula_sitemap_robots/robots_meta/cms_page',
    ];
    private const XML_ROBOTS_AI_TRAINING = 'nebula_sitemap_robots/robots_txt/block_ai_training';
    private const XML_ROBOTS_AI_BOT = 'nebula_sitemap_robots/robots_txt/';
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

    public function isAiTrainingBlocked(int $websiteId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ROBOTS_AI_TRAINING, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    /**
     * One bot's override: AiBotPolicy::ALLOW, DISALLOW, or FOLLOW for anything else (the default).
     *
     * @param string $fieldId AiCrawlers::fieldId() of the bot
     */
    public function getAiBotPolicy(string $fieldId, int $websiteId): string
    {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_ROBOTS_AI_BOT . $fieldId,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );

        return in_array($value, [AiBotPolicy::ALLOW, AiBotPolicy::DISALLOW], true) ? $value : AiBotPolicy::FOLLOW;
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
     * Whether the head prints hreflang only on a URL that is its own canonical.
     *
     * @param int $storeId
     * @return bool
     */
    public function isHreflangSelfCanonicalOnly(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_HREFLANG_SELF_CANONICAL_ONLY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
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
     * llms.txt has its own switch only, so it works with the master switch off.
     */
    public function isLlmsTxtEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_LLMS_TXT_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getLlmsTxtSummary(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_LLMS_TXT_SUMMARY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * Identifiers of the CMS pages listed under their own heading, in the order chosen.
     *
     * @return list<string>
     */
    public function getLlmsTxtPages(?int $storeId = null): array
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_LLMS_TXT_PAGES, ScopeInterface::SCOPE_STORE, $storeId);
        $identifiers = [];
        foreach (explode(',', $value) as $option) {
            // Core's page source stores "identifier|page_id" when two pages share an identifier.
            $identifier = trim(explode('|', $option)[0]);
            if ($identifier !== '') {
                $identifiers[] = $identifier;
            }
        }

        return array_values(array_unique($identifiers));
    }

    /**
     * ard.json has its own switch only, so it works with the master switch off.
     */
    public function isArdEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ARD_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * The configured sample questions, one per line, empty lines dropped.
     *
     * @return list<string>
     */
    public function getArdQueries(?int $storeId = null): array
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_ARD_QUERIES, ScopeInterface::SCOPE_STORE, $storeId);

        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', $value) ?: []),
            static fn (string $line): bool => $line !== ''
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
