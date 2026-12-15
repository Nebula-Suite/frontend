<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Nebula\LayoutStrip\Model\XmlDiff;
use PHPUnit\Framework\TestCase;

class XmlDiffTest extends TestCase
{
    private const SOURCE = '<page><body><referenceContainer name="content">'
        . '<block class="A" name="gone"/><block class="B" name="kept"/></referenceContainer></body></page>';

    public function testDroppedBlockShowsAsRemovedLine(): void
    {
        $generated = '<page><body><referenceContainer name="content"><block class="B" name="kept"/>'
            . '</referenceContainer></body></page>';

        $lines = (new XmlDiff())->diff(self::SOURCE, $generated);

        self::assertContains('-      <block class="A" name="gone"/>', $lines);
        self::assertContains(' <page>', $lines);
        self::assertContains(' ' . '      <block class="B" name="kept"/>', $lines);
        self::assertTrue(XmlDiff::hasChanges($lines));
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => $line[0] !== ' '));
    }

    public function testAddedLineShowsWithPlus(): void
    {
        $lines = (new XmlDiff())->diff('<page><body/></page>', '<page><body><block name="x"/></body></page>');

        self::assertContains('+    <block name="x"/>', $lines);
    }

    public function testFormattingAloneIsNoChange(): void
    {
        $spaced = "<page>\n\n   <body>\n<block name=\"a\"/>   </body>\n</page>";

        $lines = (new XmlDiff())->diff($spaced, '<page><body><block name="a"/></body></page>');

        self::assertFalse(XmlDiff::hasChanges($lines));
    }

    public function testUnparsableXmlFallsBackToRawLines(): void
    {
        $lines = (new XmlDiff())->diff("<page\nfoo", "<page\nbar");

        self::assertSame([' <page', '-foo', '+bar'], $lines);
    }
}
