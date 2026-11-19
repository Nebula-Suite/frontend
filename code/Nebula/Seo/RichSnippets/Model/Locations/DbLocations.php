<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Locations;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Api\LocationsInterface;
use Nebula\Seo\RichSnippets\Model\LocationData;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * The default locations source: the active rows of `nebula_richsnippets_location` linked to the current
 * store view or to all store views, cleaned again by LocationData::read().
 */
class DbLocations implements LocationsInterface
{
    /** @var array<int, list<array<string, mixed>>> */
    private array $locations = [];

    public function __construct(
        private readonly LocationResource $resource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getLocations(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!isset($this->locations[$storeId])) {
            $locations = [];
            foreach ($this->resource->getActiveRows($storeId) as $row) {
                $location = LocationData::read($row);
                if ($location !== null) {
                    $locations[] = $location;
                }
            }
            $this->locations[$storeId] = $locations;
        }

        return $this->locations[$storeId];
    }
}
