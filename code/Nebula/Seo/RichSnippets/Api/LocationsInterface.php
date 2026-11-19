<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Api;

/**
 * The business's locations for the current store view, for the Organization's `location` list.
 *
 * The seam for other sources, like Api\StoreDetailsInterface: the default, Model\Locations\DbLocations,
 * reads the locations entered under Marketing > Rich Snippet Locations. A shop or a later Nebula Pro
 * store locator can prefer its own implementation in di.xml. Return only what is valid (run a row
 * through Model\LocationData::read() when in doubt), and only data that is the same for every visitor:
 * the home page is held in the full page cache. A source with its own storage must also clean the
 * Model\Location::CACHE_TAG cache tag when its data changes, or the cached home page keeps the old list.
 */
interface LocationsInterface
{
    /**
     * In display order. `business_type` is a LocalBusiness subtype or '' for LocalBusiness; latitude and
     * longitude are both set or both null; opening_hours holds the open days only, keyed Mo..Su.
     *
     * @return list<array{id: int, name: string, business_type: string, street: string, postcode: string, city: string, region: string, country_id: string, telephone: string, email: string, latitude: ?float, longitude: ?float, opening_hours: array<string, array{opens: string, closes: string}>}>
     */
    public function getLocations(): array;
}
