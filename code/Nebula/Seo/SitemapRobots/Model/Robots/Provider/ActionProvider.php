<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots\Provider;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * Restrict: $robots on pages with one of $actions, such as search results or the 404 page
 * (virtual types in etc/di.xml). With $configFlag set, only while that store scoped flag is on.
 */
class ActionProvider implements RobotsProviderInterface
{
    /**
     * @param list<string>|array<string, string> $actions Full action names.
     * @param string $robots The directives to add, such as NOINDEX.
     * @param string $configFlag Config path of the opt-out flag, empty for always on.
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $actions = [],
        private readonly string $robots = 'NOINDEX',
        private readonly string $configFlag = ''
    ) {
    }

    public function provide(RobotsContext $context): ?string
    {
        if (!in_array($context->fullActionName, $this->actions, true)) {
            return null;
        }
        if ($this->configFlag === '') {
            return $this->robots;
        }

        return $this->scopeConfig->isSetFlag($this->configFlag, ScopeInterface::SCOPE_STORE, $context->storeId)
            ? $this->robots
            : null;
    }
}
