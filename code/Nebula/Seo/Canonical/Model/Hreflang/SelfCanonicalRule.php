<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Hreflang;

use Nebula\Seo\SitemapRobots\Model\Robots\Provider\FilterProvider;

/**
 * Hreflang belongs only on a page that is its own canonical: a filtered, sorted or resized
 * listing or a later page canonicalises elsewhere, so its alternates would point at the wrong set.
 */
class SelfCanonicalRule
{
    /**
     * @param list<string> $presentationParams Sort and page size parameters, which change the order
     *     of a listing but never its canonical.
     */
    public function __construct(
        private readonly FilterProvider $filter,
        private readonly string $pageParam = 'p',
        private readonly array $presentationParams = [
            'product_list_order',
            'product_list_dir',
            'product_list_mode',
            'product_list_limit',
        ]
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
        foreach ([...$this->filter->watched($storeId), ...$this->presentationParams] as $param) {
            $value = $params[$param] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                return false;
            }
        }

        return true;
    }
}
