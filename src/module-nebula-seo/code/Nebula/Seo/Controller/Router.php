<?php

declare(strict_types=1);

namespace Nebula\Seo\Controller;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\Url;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * Serves the HTML sitemap at its configured URL key. With the page off, it matches nothing, so a
 * CMS page or URL rewrite on that path works as before.
 */
class Router implements RouterInterface
{
    public const ROUTE = 'nebula_sitemap';

    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (!$request instanceof HttpRequest || $request->getModuleName() === self::ROUTE) {
            return null;
        }

        $storeId = (int) $this->storeManager->getStore()->getId();
        $urlKey = $this->config->getHtmlSitemapUrlKey($storeId);
        if (
            $urlKey === ''
            || trim($request->getPathInfo(), '/') !== $urlKey
            || !$this->config->isHtmlSitemapEnabled($storeId)
        ) {
            return null;
        }

        $request->setModuleName(self::ROUTE)
            ->setControllerName('index')
            ->setActionName('index');
        $request->setAlias(Url::REWRITE_REQUEST_PATH_ALIAS, $urlKey);

        return $this->actionFactory->create(Forward::class);
    }
}
