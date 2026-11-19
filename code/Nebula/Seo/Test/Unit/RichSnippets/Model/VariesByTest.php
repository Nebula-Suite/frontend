<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\VariesBy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VariesByTest extends TestCase
{
    public function testMapReadsPairs(): void
    {
        self::assertSame(
            ['color' => 'color', 'dikte' => 'size', 'leeftijd' => 'suggestedAge'],
            VariesBy::map('color=color, dikte=SIZE;leeftijd=suggestedage')
        );
    }

    #[DataProvider('cleanCases')]
    public function testCleanKeepsOnlyValidPairs(string $value, string $expected): void
    {
        self::assertSame($expected, VariesBy::clean($value));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function cleanCases(): array
    {
        return [
            'pairs' => ['color=color,dikte=size', 'color=color,dikte=size'],
            'newlines and spaces' => ["Kleur = color\n dikte=size", 'kleur=color,dikte=size'],
            'unknown property dropped' => ['dikte=thickness,color=color', 'color=color'],
            'no property dropped' => ['dikte,color=', ''],
            'bad code dropped' => ["1x=size,a'b=color", ''],
            'first pair per code wins' => ['dikte=size,dikte=material', 'dikte=size'],
            'empty' => ['  ', ''],
        ];
    }
}
