<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Api;

/**
 * Hreflang alternates for a sitemap URL that is not one of the seam's entity types, such as a
 * filtered category page another module adds to the sitemap.
 *
 * Model\Sitemap\HreflangLinks asks these, in di.xml order, only for a URL with no recorded entity.
 * The first answer that is not null wins, and it prints under the same rule as an entity's
 * alternates (at least two entries, plus x-default).
 */
interface SitemapUrlAlternatesProviderInterface
{
    /**
     * @param string $url The sitemap item URL as core passes it to the row: a path relative to the
     *                    store's link base URL.
     * @return list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}>|null
     *         Null when this provider does not own $url; an empty list when it owns it and it has
     *         no alternates.
     */
    public function getAlternates(int $storeId, string $url): ?array;
}
