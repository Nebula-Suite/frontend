<?php

declare(strict_types=1);

namespace Nebula\Seo\Controller\LlmsTxt;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\LlmsTxt\Controller\Router;
use Nebula\Seo\LlmsTxt\Model\Builder;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * The llms.txt response as a raw text body, so no theme wraps it. LlmsTxt\Controller\Router reaches it;
 * a request on any other path (the standard router's /nebula_sitemap/llmsTxt) gets the 404 page.
 */
class Index implements HttpGetActionInterface
{
    public const XML_PATH_PAGE_CACHE_TTL = 'system/full_page_cache/ttl';

    public function __construct(
        private readonly HttpRequest $request,
        private readonly ResultFactory $resultFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly Builder $builder,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function execute(): ResultInterface
    {
        if (
            trim((string) $this->request->getPathInfo(), '/') !== Router::PATH
            || !$this->config->isLlmsTxtEnabled((int) $this->storeManager->getStore()->getId())
        ) {
            /** @var Forward $forward */
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);

            return $forward->forward('noroute');
        }

        $ttl = (int) $this->scopeConfig->getValue(self::XML_PATH_PAGE_CACHE_TTL);
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHeader('Content-Type', 'text/plain; charset=UTF-8', true);
        // Public headers plus the tag let the page cache store the file and drop it on a category or CMS save.
        $result->setHeader('Pragma', 'cache', true);
        $result->setHeader('Cache-Control', sprintf('public, max-age=%1$d, s-maxage=%1$d', $ttl), true);
        $result->setHeader('X-Magento-Tags', Builder::CACHE_TAG, true);
        $result->setContents($this->builder->build());

        return $result;
    }
}
