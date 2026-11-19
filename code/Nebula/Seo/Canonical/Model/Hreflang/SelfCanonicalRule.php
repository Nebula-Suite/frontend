<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Hreflang;

use Nebula\Seo\SitemapRobots\Model\Robots\Provider\FilterProvider;

/**
 * Hreflang belongs only on a page that is its own canonical: a filtered listing or a later
 * page canonicalises elsewhere, so its alternates would point at the wrong set.
 */
class SelfCanonicalRule
{
    public function __construct(
        private readonly FilterProvider $filter,
        private readonly string $pageParam = 'p'
    ) {
    }

    /**
     * Whether a request with these query parameters is a self canonical URL.
     *
     * @param array<string, mixed> $params
     * @param int $storeId
     * @return bool
     */
    public function isSelfCanonical(array $params, int $storeId): bool
    {
        if ((int) ($params[$this->pageParam] ?? 1) > 1) {
            return false;
        }
        foreach ($this->filter->watched($storeId) as $param) {
            $value = $params[$param] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                return false;
            }
        }

        return true;
    }
}
