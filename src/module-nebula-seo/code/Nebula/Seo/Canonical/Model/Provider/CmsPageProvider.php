<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Provider;

use Magento\Cms\Helper\Page as PageHelper;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Canonical\Api\CanonicalCandidate;
use Nebula\Seo\Canonical\Api\CanonicalProviderInterface;

/**
 * A CMS page's URL, and the store root for the page set as home page (reachable at its own URL key
 * too) and for the "/" route.
 */
class CmsPageProvider implements CanonicalProviderInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Page $page,
        private readonly PageHelper $pageHelper,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function getCandidate(): ?CanonicalCandidate
    {
        $action = $this->request->getFullActionName();
        $store = $this->storeManager->getStore();

        if ($action === 'cms_index_index') {
            return new CanonicalCandidate($store->getBaseUrl());
        }
        if ($action !== 'cms_page_view' || !$this->page->getId()) {
            return null;
        }

        $home = (string) $this->scopeConfig->getValue(
            PageHelper::XML_PATH_HOME_PAGE,
            ScopeInterface::SCOPE_STORE,
            $store->getId()
        );
        if ($this->page->getIdentifier() === $home) {
            return new CanonicalCandidate($store->getBaseUrl());
        }

        return new CanonicalCandidate((string) $this->pageHelper->getPageUrl($this->page->getId()));
    }
}
