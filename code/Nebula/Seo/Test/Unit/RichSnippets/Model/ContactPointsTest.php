<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\ContactPoints;
use PHPUnit\Framework\TestCase;

class ContactPointsTest extends TestCase
{
    public function testCleanKeepsCompleteRowsAndSplitsTheLists(): void
    {
        $posted = json_encode([
            [
                'contact_type' => ' customer service ',
                'telephone' => '+31 (0)10 123 45 67',
                'email' => '',
                'area_served' => 'NL, BE, NL',
                'available_language' => 'Dutch,English',
            ],
            ['contact_type' => 'sales', 'telephone' => '', 'email' => 'sales@example.com'],
        ]);

        self::assertSame([
            [
                'contact_type' => 'customer service',
                'telephone' => '+31 (0)10 123 45 67',
                'email' => '',
                'area_served' => ['NL', 'BE'],
                'available_language' => ['Dutch', 'English'],
            ],
            [
                'contact_type' => 'sales',
                'telephone' => '',
                'email' => 'sales@example.com',
                'area_served' => [],
                'available_language' => [],
            ],
        ], json_decode(ContactPoints::clean($posted), true));
    }

    public function testCleanDropsEmptyAndIncompleteRows(): void
    {
        $posted = json_encode([
            ['contact_type' => '', 'telephone' => '', 'email' => ''],
            ['contact_type' => 'sales', 'telephone' => '', 'email' => ''],
            ['contact_type' => '', 'telephone' => '+3110', 'email' => ''],
            ['contact_type' => 'sales', 'telephone' => 'call us', 'email' => 'not an address'],
            'not a row',
        ]);

        self::assertSame('', ContactPoints::clean($posted));
    }

    public function testCleanStripsMarkupAndCutsLengths(): void
    {
        $rows = json_decode(ContactPoints::clean(json_encode([[
            'contact_type' => '<b>support</b>' . str_repeat('x', 80),
            'email' => 'help@example.com',
            'area_served' => ['<script>NL</script>', ['nested']],
        ]])), true);

        self::assertSame('support' . str_repeat('x', 53), $rows[0]['contact_type']);
        self::assertSame(['NL'], $rows[0]['area_served']);
    }

    public function testCleanCapsTheRowCount(): void
    {
        $row = ['contact_type' => 'sales', 'email' => 'sales@example.com'];
        $rows = json_decode(ContactPoints::clean(json_encode(array_fill(0, 15, $row))), true);

        self::assertCount(ContactPoints::MAX_ROWS, $rows);
    }

    public function testNotJsonOrEmptyInherits(): void
    {
        self::assertSame('', ContactPoints::clean('{broken'));
        self::assertSame('', ContactPoints::clean('[]'));
        self::assertSame('', ContactPoints::clean(''));
        self::assertSame('', ContactPoints::clean(42));
        self::assertSame([], ContactPoints::rows('"a string"'));
    }
}
