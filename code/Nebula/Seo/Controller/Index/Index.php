<?php

declare(strict_types=1);

namespace Nebula\Seo\Controller\Index;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Url;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * The HTML sitemap page. Only Controller\Router reaches it (it sets the URL key as the alias), so the
 * page has one URL; anything else gets the 404 page.
 */
class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly PageFactory $pageFactory,
        private readonly ForwardFactory $forwardFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config
    ) {
    }

    public function execute(): ResultInterface
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        // The standard router also sets this alias (to the raw path) on a direct /nebula_sitemap
        // request, so only the configured URL key counts as having come through Controller\Router.
        $urlKey = $this->config->getHtmlSitemapUrlKey($storeId);
        if (
            !$this->config->isHtmlSitemapEnabled($storeId)
            || $urlKey === ''
            || $this->request->getAlias(Url::REWRITE_REQUEST_PATH_ALIAS) !== $urlKey
        ) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Sitemap'));

        return $page;
    }
}
