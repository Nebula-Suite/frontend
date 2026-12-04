<?php

declare(strict_types=1);

namespace Nebula\Seo\Ard\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Controller\Ard\Index;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * Serves /.well-known/ard.json while it is enabled for the store view. Off, it matches nothing, so the request
 * ends where it did before: a CMS page or URL rewrite on that path, else the 404 page.
 */
class Router implements RouterInterface
{
    public const PATH = '.well-known/ard.json';

    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (
            !$request instanceof HttpRequest
            || trim((string) $request->getPathInfo(), '/') !== self::PATH
            || !$this->config->isArdEnabled((int) $this->storeManager->getStore()->getId())
        ) {
            return null;
        }

        return $this->actionFactory->create(Index::class);
    }
}
