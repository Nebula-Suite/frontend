<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots\Provider;

use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * Restrict: $robots on any page whose query has one of $params with a value, such as Free's
 * price and cat filter URLs. Find Pro's filtered category rule sets robots itself and keeps its own value.
 */
class QueryParamProvider implements RobotsProviderInterface
{
    /**
     * @param list<string>|array<string, string> $params Query parameter names.
     * @param string $robots The directives to add.
     */
    public function __construct(
        private readonly array $params = [],
        private readonly string $robots = 'NOINDEX,FOLLOW'
    ) {
    }

    public function provide(RobotsContext $context): ?string
    {
        foreach ($this->params as $param) {
            $value = $context->params[$param] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                return $this->robots;
            }
        }

        return null;
    }
}
