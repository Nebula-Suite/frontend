<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\AdditionalProperties;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AdditionalPropertiesTest extends TestCase
{
    #[DataProvider('cleanCases')]
    public function testClean(mixed $value, string $expected): void
    {
        self::assertSame($expected, AdditionalProperties::clean($value));
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function cleanCases(): array
    {
        return [
            'text and unit lines' => ["kwaliteit\r\n dikte_decimal : MMT \n", "kwaliteit\ndikte_decimal:MMT"],
            'commas split too' => ['kwaliteit, cal_lengte:CMT', "kwaliteit\ncal_lengte:CMT"],
            'unknown unit dropped' => ["dikte_decimal:XYZ\nkwaliteit", 'kwaliteit'],
            'lower case unit dropped' => ['dikte_decimal:mmt', ''],
            'repeated code kept once' => ["kwaliteit\nkwaliteit:MMT", 'kwaliteit'],
            'invalid code dropped' => ["Kwaliteit\nx'; drop\n<b>dikte</b>", ''],
            'empty inherits' => ['   ', ''],
            'array' => [['kwaliteit'], ''],
        ];
    }

    public function testCutAtMaxRows(): void
    {
        $lines = implode("\n", array_map(static fn (int $i): string => 'attr_' . $i, range(1, 25)));

        self::assertCount(AdditionalProperties::MAX_ROWS, AdditionalProperties::rows($lines));
    }

    public function testRowsReadBackTheCleanedValue(): void
    {
        self::assertSame(
            [['attribute' => 'kwaliteit', 'unit' => ''], ['attribute' => 'dikte_decimal', 'unit' => 'MMT']],
            AdditionalProperties::rows("kwaliteit\ndikte_decimal:MMT\nbad:QQQ")
        );
    }
}
