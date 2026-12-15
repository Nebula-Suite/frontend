<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots\Provider;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\FilterableAttributes;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * Restrict: $robots on any page filtered by a layered navigation parameter: every filterable
 * attribute plus $params (cat), minus the attributes on the store view's Keep Indexable list.
 */
class FilterProvider implements RobotsProviderInterface
{
    public const KEEP_INDEXABLE = 'nebula_sitemap_robots/filter/keep_indexable';

    /**
     * @param list<string>|array<string, string> $params Filter parameters that are not attributes.
     * @param string $robots The directives to add.
     */
    public function __construct(
        private readonly FilterableAttributes $attributes,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $params = [],
        private readonly string $robots = 'NOINDEX,FOLLOW'
    ) {
    }

    public function provide(RobotsContext $context): ?string
    {
        if ($context->params === []) {
            return null;
        }

        foreach ($this->watched($context->storeId) as $param) {
            $value = $context->params[$param] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                return $this->robots;
            }
        }

        return null;
    }

    /**
     * The query parameters that make a page a filter page for the store view.
     *
     * @return list<string>
     */
    public function watched(int $storeId): array
    {
        $watched = array_unique([...array_values($this->params), ...$this->attributes->codes()]);

        return array_values(array_diff($watched, $this->keepIndexable($storeId)));
    }

    /**
     * @return list<string>
     */
    private function keepIndexable(int $storeId): array
    {
        $value = (string) $this->scopeConfig->getValue(self::KEEP_INDEXABLE, ScopeInterface::SCOPE_STORE, $storeId);

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
