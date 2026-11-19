<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Batch;

use Magento\Sitemap\Model\Batch\Sitemap as CoreBatchSitemap;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangRows;

/**
 * Core batch sitemap (Generation Method: Batch, run by the cron observer) with the same hreflang
 * alternates per `<url>` as the standard method.
 */
class Sitemap extends CoreBatchSitemap
{
    use HreflangRows;
}
