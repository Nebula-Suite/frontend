<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\ResourceModel\Location;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\Seo\RichSnippets\Model\Location;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'location_id';

    protected function _construct(): void
    {
        $this->_init(Location::class, LocationResource::class);
    }
}
