<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model;

use Magento\Sitemap\Model\Sitemap as CoreSitemap;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangRows;

/**
 * Core sitemap with hreflang alternates per `<url>`.
 *
 * A preference, because the row and the urlset header are built in protected methods that a
 * plugin cannot reach. Everything else (items, splitting, index file, robots.txt) stays core's.
 */
class Sitemap extends CoreSitemap
{
    use HreflangRows;
}
