<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Hreflang;

use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;

/**
 * Absolute URL of a product, category or CMS page in one store view, or null when the store view
 * does not serve it (so it gets no alternate). The base is the store's link base URL.
 *
 * Catalog: the entity's own (non-redirect) url_rewrite request path in that store.
 * CMS: the page identifier, when Magento's router would serve this page for it in that store
 * (Page::checkIdentifier, the same lookup the CMS router uses). This does not rely on cms-page
 * url_rewrites, which a store view can lack, and it picks the right page when two pages share an
 * identifier in different store views. The store's home page maps to the base URL itself.
 * Landing page: see LandingPageUrlPath.
 */
class EntityUrlResolver
{
    private const REWRITE_ENTITY_TYPE = [
        Provider::ENTITY_PRODUCT => 'product',
        Provider::ENTITY_CATEGORY => 'category',
    ];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlFinderInterface $urlFinder,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly PageResource $pageResource,
        private readonly LandingPageUrlPath $landingPageUrlPath
    ) {
    }

    public function resolve(string $entityType, int $entityId, int $storeId): ?string
    {
        $path = match ($entityType) {
            Provider::ENTITY_CMS_PAGE => $this->cmsPath($entityId, $storeId),
            Provider::ENTITY_LANDING_PAGE => $this->landingPageUrlPath->resolve($entityId, $storeId),
            default => $this->catalogPath($entityType, $entityId, $storeId),
        };
        if ($path === null) {
            return null;
        }

        $baseUrl = $this->storeManager->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK);

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    }

    private function catalogPath(string $entityType, int $entityId, int $storeId): ?string
    {
        $rewriteType = self::REWRITE_ENTITY_TYPE[$entityType] ?? null;
        if ($rewriteType === null) {
            return null;
        }

        $rewrite = $this->urlFinder->findOneByData([
            UrlRewrite::ENTITY_TYPE => $rewriteType,
            UrlRewrite::ENTITY_ID => $entityId,
            UrlRewrite::STORE_ID => $storeId,
            UrlRewrite::REDIRECT_TYPE => 0,
        ]);

        return $rewrite === null ? null : (string) $rewrite->getRequestPath();
    }

    private function cmsPath(int $pageId, int $storeId): ?string
    {
        try {
            $identifier = (string) $this->pageRepository->getById($pageId)->getIdentifier();
        } catch (NoSuchEntityException) {
            return null;
        }

        if ($identifier === '' || (int) $this->pageResource->checkIdentifier($identifier, $storeId) !== $pageId) {
            return null;
        }

        return $identifier === $this->homeIdentifier($storeId) ? '' : $identifier;
    }

    /**
     * web/default/cms_home_page may hold "identifier|id"; only the identifier is a request path.
     */
    private function homeIdentifier(int $storeId): string
    {
        $home = (string) $this->scopeConfig->getValue(
            'web/default/cms_home_page',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return explode('|', $home)[0];
    }
}
