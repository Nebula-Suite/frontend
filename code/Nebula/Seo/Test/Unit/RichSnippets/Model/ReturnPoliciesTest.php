<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\ReturnPolicies;
use PHPUnit\Framework\TestCase;

class ReturnPoliciesTest extends TestCase
{
    public function testCleanKeepsOnePolicyPerCountry(): void
    {
        $posted = json_encode([
            [
                'country' => ' nl ',
                'category' => 'MerchantReturnFiniteReturnWindow',
                'days' => '30',
                'method' => 'ReturnByMail',
                'fees' => 'FreeReturn',
            ],
            ['country' => 'BE', 'category' => 'MerchantReturnUnlimitedWindow', 'days' => '14', 'method' => 'ReturnInStore'],
            ['country' => 'NL', 'category' => 'MerchantReturnNotPermitted'],
        ]);

        self::assertSame([
            [
                'country' => 'NL',
                'category' => 'MerchantReturnFiniteReturnWindow',
                'days' => 30,
                'method' => 'ReturnByMail',
                'fees' => 'FreeReturn',
            ],
            [
                'country' => 'BE',
                'category' => 'MerchantReturnUnlimitedWindow',
                'days' => 0,
                'method' => 'ReturnInStore',
                'fees' => '',
            ],
        ], json_decode(ReturnPolicies::clean($posted), true));
    }

    public function testNoReturnsKeepsNoDaysMethodOrFees(): void
    {
        $rows = ReturnPolicies::rows((string) json_encode([[
            'country' => 'DE',
            'category' => 'MerchantReturnNotPermitted',
            'days' => '30',
            'method' => 'ReturnByMail',
            'fees' => 'FreeReturn',
        ]]));

        self::assertSame(
            [['country' => 'DE', 'category' => 'MerchantReturnNotPermitted', 'days' => 0, 'method' => '', 'fees' => '']],
            $rows
        );
    }

    public function testCleanDropsEmptyAndIncompleteRows(): void
    {
        $posted = json_encode([
            ['country' => '', 'category' => 'MerchantReturnUnlimitedWindow'],
            ['country' => 'NLD', 'category' => 'MerchantReturnUnlimitedWindow'],
            ['country' => 'NL', 'category' => 'Whenever'],
            ['country' => 'NL', 'category' => 'MerchantReturnFiniteReturnWindow', 'days' => ''],
            ['country' => 'NL', 'category' => 'MerchantReturnFiniteReturnWindow', 'days' => '4000'],
            ['country' => 'NL', 'category' => 'MerchantReturnFiniteReturnWindow', 'days' => '1.5'],
            'not a row',
        ]);

        self::assertSame('', ReturnPolicies::clean($posted));
    }

    public function testUnknownMethodAndFeesAreDropped(): void
    {
        $rows = ReturnPolicies::rows((string) json_encode([[
            'country' => 'FR',
            'category' => 'MerchantReturnUnlimitedWindow',
            'method' => '<b>ReturnByMail</b>',
            'fees' => 'ReturnShippingFees',
        ]]));

        self::assertSame('', $rows[0]['method']);
        self::assertSame('', $rows[0]['fees']);
    }

    public function testNotJsonIsEmpty(): void
    {
        self::assertSame('', ReturnPolicies::clean('{not json'));
        self::assertSame([], ReturnPolicies::rows(''));
        self::assertSame('', ReturnPolicies::clean(['x' => 1]));
    }

    public function testRowsStopAtTheMaximum(): void
    {
        $rows = [];
        foreach (range(0, ReturnPolicies::MAX_ROWS + 4) as $i) {
            $rows[] = ['country' => chr(65 + intdiv($i, 26)) . chr(65 + $i % 26), 'category' => 'MerchantReturnUnlimitedWindow'];
        }

        self::assertCount(ReturnPolicies::MAX_ROWS, ReturnPolicies::rows((string) json_encode($rows)));
    }
}
