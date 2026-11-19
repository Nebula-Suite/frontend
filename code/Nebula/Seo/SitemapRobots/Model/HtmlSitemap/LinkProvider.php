<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\HtmlSitemap;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Cms\Helper\Page as CmsPageHelper;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * The links on the HTML sitemap page of the current store view.
 */
class LinkProvider
{
    /** Store config paths of CMS pages that are not content: home, 404 and no-cookies. */
    private const SYSTEM_PAGE_PATHS = [
        CmsPageHelper::XML_PATH_HOME_PAGE,
        CmsPageHelper::XML_PATH_NO_ROUTE_PAGE,
        CmsPageHelper::XML_PATH_NO_COOKIES_PAGE,
    ];

    public function __construct(
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CategoryTree $categoryTree,
        private readonly Config $config
    ) {
    }

    /**
     * Active categories shown in the menu, below the store's root category, to the configured depth.
     *
     * @return list<array{id: int, name: string, url: string, children: list<mixed>}>
     */
    public function getCategories(): array
    {
        $store = $this->storeManager->getStore();
        $depth = $this->config->getHtmlSitemapCategoryDepth((int) $store->getId());
        $rootId = (int) $store->getRootCategoryId();
        if ($depth === 0 || $rootId === 0) {
            return [];
        }

        return $this->categoryTree->build($this->categoryRows($depth), $rootId);
    }

    /**
     * The menu categories one level below the store's root category, by position.
     *
     * @return list<array{id: int, parent_id: int, name: string, url: string}>
     */
    public function getTopCategories(): array
    {
        return $this->categoryRows(1);
    }

    /**
     * @return list<array{id: int, parent_id: int, name: string, url: string}>
     */
    private function categoryRows(int $depth): array
    {
        $store = $this->storeManager->getStore();
        $storeId = (int) $store->getId();
        $rootId = (int) $store->getRootCategoryId();
        if ($rootId === 0) {
            return [];
        }

        $collection = $this->categoryCollectionFactory->create();
        $collection->setStoreId($storeId)
            ->addAttributeToSelect('name')
            ->addIsActiveFilter()
            ->addAttributeToFilter('include_in_menu', 1)
            ->addFieldToFilter('path', ['like' => Category::TREE_ROOT_ID . '/' . $rootId . '/%'])
            ->addFieldToFilter('level', ['lteq' => 1 + $depth])
            ->addUrlRewriteToResult()
            ->setOrder('level', 'ASC')
            ->setOrder('position', 'ASC');

        $rows = [];
        /** @var Category $category */
        foreach ($collection as $category) {
            $rows[] = [
                'id' => (int) $category->getId(),
                'parent_id' => (int) $category->getParentId(),
                'name' => (string) $category->getName(),
                'url' => (string) $category->getUrl(),
            ];
        }

        return $rows;
    }

    /**
     * Active CMS pages of the store view, by title, without the home, 404 and no-cookies pages.
     *
     * @return list<array{id: int, identifier: string, title: string, url: string}>
     */
    public function getPages(): array
    {
        $store = $this->storeManager->getStore();
        $storeId = (int) $store->getId();

        $collection = $this->pageCollectionFactory->create();
        $collection->addStoreFilter($storeId)
            ->addFieldToFilter('is_active', 1)
            ->setOrder('title', 'ASC');
        $excluded = $this->systemPageIdentifiers($storeId);
        if ($excluded !== []) {
            $collection->addFieldToFilter('identifier', ['nin' => $excluded]);
        }

        $pages = [];
        foreach ($collection as $page) {
            // A page for all store views and one for this store view can share an identifier: one link.
            $url = $store->getUrl(null, ['_direct' => (string) $page->getIdentifier()]);
            $pages[$url] ??= [
                'id' => (int) $page->getId(),
                'identifier' => (string) $page->getIdentifier(),
                'title' => (string) $page->getTitle(),
                'url' => $url,
            ];
        }

        return array_values($pages);
    }

    /**
     * @return list<string>
     */
    private function systemPageIdentifiers(int $storeId): array
    {
        $identifiers = [];
        foreach (self::SYSTEM_PAGE_PATHS as $path) {
            // Stored as "identifier" or "identifier|page_id".
            $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
            $identifier = explode('|', $value)[0];
            if ($identifier !== '') {
                $identifiers[] = $identifier;
            }
        }

        return $identifiers;
    }
}
