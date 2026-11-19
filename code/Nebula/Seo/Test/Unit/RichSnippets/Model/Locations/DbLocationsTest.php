<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Locations;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Locations\DbLocations;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;
use PHPUnit\Framework\TestCase;

class DbLocationsTest extends TestCase
{
    public function testMapsTheActiveRowsOfTheStoreViewAndSkipsUnusableOnes(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $resource = $this->createMock(LocationResource::class);
        $resource->expects(self::once())->method('getActiveRows')->with(3)->willReturn([
            [
                'location_id' => '4',
                'name' => 'Utrecht',
                'business_type' => 'WholesaleStore',
                'street' => 'Industrieweg 1',
                'postcode' => '3542 AD',
                'city' => 'Utrecht',
                'region' => 'Utrecht',
                'country_id' => 'NL',
                'telephone' => '+31 30 123 45 67',
                'email' => '',
                'latitude' => '52.0907374',
                'longitude' => '5.1214201',
                'opening_hours' => '{"Mo":{"opens":"08:00","closes":"17:00"}}',
            ],
            ['location_id' => '5', 'name' => '', 'street' => 'Weg 1', 'city' => 'Utrecht', 'country_id' => 'NL'],
        ]);

        $locations = new DbLocations($resource, $storeManager);
        $expected = [[
            'id' => 4,
            'name' => 'Utrecht',
            'business_type' => 'WholesaleStore',
            'street' => 'Industrieweg 1',
            'postcode' => '3542 AD',
            'city' => 'Utrecht',
            'region' => 'Utrecht',
            'country_id' => 'NL',
            'telephone' => '+31 30 123 45 67',
            'email' => '',
            'latitude' => 52.0907374,
            'longitude' => 5.1214201,
            'opening_hours' => ['Mo' => ['opens' => '08:00', 'closes' => '17:00']],
        ]];

        self::assertSame($expected, $locations->getLocations());
        self::assertSame($expected, $locations->getLocations(), 'read once per store view');
    }
}
