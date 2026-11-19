<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\ShippingDetails;
use PHPUnit\Framework\TestCase;

class ShippingDetailsTest extends TestCase
{
    public function testCleansACompleteRow(): void
    {
        $rows = ShippingDetails::rows((string) json_encode([
            ['country' => ' nl ', 'rate' => '4,5', 'handling_min' => '0', 'handling_max' => '1',
                'transit_min' => 1, 'transit_max' => '2'],
        ]));

        self::assertSame([
            ['country' => 'NL', 'rate' => '4.50', 'handling_min' => 0, 'handling_max' => 1,
                'transit_min' => 1, 'transit_max' => 2],
        ], $rows);
    }

    public function testFreeShippingAndDaysNotStated(): void
    {
        self::assertSame([
            ['country' => 'BE', 'rate' => '0.00', 'handling_min' => -1, 'handling_max' => -1,
                'transit_min' => -1, 'transit_max' => -1],
        ], ShippingDetails::rows('[{"country":"BE","rate":"0"}]'));
    }

    public function testOneSideOfARangeIsBothAndAReversedRangeTurnsAround(): void
    {
        $row = ShippingDetails::rows(
            '[{"country":"DE","rate":"85","handling_max":"2","transit_min":"5","transit_max":"3"}]'
        )[0];

        self::assertSame([2, 2, 3, 5], [$row['handling_min'], $row['handling_max'], $row['transit_min'], $row['transit_max']]);
    }

    public function testDropsIncompleteAndInvalidRows(): void
    {
        $rows = ShippingDetails::rows((string) json_encode([
            ['country' => 'NL'],
            ['rate' => '5'],
            ['country' => 'NLD', 'rate' => '5'],
            ['country' => 'BE', 'rate' => '-1'],
            ['country' => 'BE', 'rate' => '1.999'],
            ['country' => 'BE', 'rate' => '100000'],
            ['country' => 'FR', 'rate' => '<b>5</b>'],
            'not a row',
        ]));

        self::assertSame([], $rows);
    }

    public function testDaysOutOfRangeAreNotStated(): void
    {
        $row = ShippingDetails::rows('[{"country":"LU","rate":"9","handling_min":"100","transit_min":"-2","transit_max":"1.5"}]')[0];

        self::assertSame([-1, -1, -1, -1], [$row['handling_min'], $row['handling_max'], $row['transit_min'], $row['transit_max']]);
    }

    public function testFirstRowPerCountryWinsAndRowsAreCapped(): void
    {
        $rows = ShippingDetails::rows('[{"country":"NL","rate":"4"},{"country":"nl","rate":"9"}]');
        self::assertCount(1, $rows);
        self::assertSame('4.00', $rows[0]['rate']);

        $many = [];
        foreach (range(0, 40) as $i) {
            $many[] = ['country' => chr(65 + intdiv($i, 26)) . chr(65 + $i % 26), 'rate' => '1'];
        }
        self::assertCount(ShippingDetails::MAX_ROWS, ShippingDetails::rows((string) json_encode($many)));
    }

    public function testCleanStoresJsonAndEmptyInherits(): void
    {
        self::assertSame('', ShippingDetails::clean(''));
        self::assertSame('', ShippingDetails::clean('not json'));
        self::assertSame('', ShippingDetails::clean('[{"country":"NL"}]'));
        self::assertSame(
            '[{"country":"NL","rate":"75.00","handling_min":1,"handling_max":2,"transit_min":1,"transit_max":1}]',
            ShippingDetails::clean('[{"country":"NL","rate":"75","handling_min":"1","handling_max":"2","transit_min":"1"}]')
        );
    }
}
