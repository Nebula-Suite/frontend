<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots\Provider;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * Override, last: core's Design > Search Engine Robots default, the value Magento prints when
 * nothing else set robots. Restrict providers tighten this one when no other override answered.
 */
class StoreDefaultProvider implements RobotsProviderInterface
{
    private const CORE_DEFAULT = 'design/search_engine_robots/default_robots';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function provide(RobotsContext $context): ?string
    {
        $value = (string) $this->scopeConfig->getValue(self::CORE_DEFAULT, ScopeInterface::SCOPE_STORE, $context->storeId);

        return $value !== '' ? $value : null;
    }
}
