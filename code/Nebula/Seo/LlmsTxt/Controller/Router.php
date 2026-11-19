<?php

declare(strict_types=1);

namespace Nebula\Seo\LlmsTxt\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Controller\LlmsTxt\Index;
use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * Serves /llms.txt while it is enabled for the store view. Off, it matches nothing, so the request
 * ends where it did before: a CMS page or URL rewrite on that path, else the 404 page.
 */
class Router implements RouterInterface
{
    public const PATH = 'llms.txt';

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
            || !$this->config->isLlmsTxtEnabled((int) $this->storeManager->getStore()->getId())
        ) {
            return null;
        }

        return $this->actionFactory->create(Index::class);
    }
}
