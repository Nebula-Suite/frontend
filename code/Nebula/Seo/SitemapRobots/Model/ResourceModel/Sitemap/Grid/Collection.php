<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\ResourceModel\Sitemap\Grid;

use Magento\Sitemap\Model\ResourceModel\Sitemap\Collection as CoreCollection;
use Nebula\Seo\SitemapRobots\Model\Sitemap\Status;

/**
 * The sitemap collection behind the Nebula grid, with the last-run status joined on. Bound to the
 * grid's `sitemap.collection` alias only; every other consumer keeps the core collection.
 */
class Collection extends CoreCollection
{
    /**
     * @inheritDoc
     */
    protected function _initSelect()
    {
        parent::_initSelect();

        $this->getSelect()->joinLeft(
            ['nebula_status' => $this->getTable(Status::TABLE)],
            'nebula_status.sitemap_id = main_table.sitemap_id',
            ['url_count', 'hreflang_enabled', 'last_error']
        );

        return $this;
    }
}
