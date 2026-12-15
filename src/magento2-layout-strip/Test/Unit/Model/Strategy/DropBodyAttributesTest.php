<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model\Strategy;

use DOMDocument;
use Nebula\LayoutStrip\Model\Strategy\DropBodyAttributes;
use PHPUnit\Framework\TestCase;

class DropBodyAttributesTest extends TestCase
{
    public function testDropsBodyAttributesOnly(): void
    {
        $document = new DOMDocument();
        $document->loadXML(
            '<page><html><attribute name="lang" value="en"/></html><head><attribute name="h" value="1"/></head>'
            . '<body><attribute name="itemtype" value="http://schema.org/Product"/>'
            . '<attribute name="itemscope" value="itemscope"/><container name="c"/></body></page>'
        );

        $result = (new DropBodyAttributes())->apply($document);

        self::assertSame($document, $result);
        self::assertSame(0, $document->getElementsByTagName('body')->item(0)?->getElementsByTagName('attribute')->length);
        self::assertSame(2, $document->getElementsByTagName('attribute')->length);
        self::assertSame(1, $document->getElementsByTagName('container')->length);
    }

    public function testLeavesLayoutRootFilesAlone(): void
    {
        $xml = '<layout><container name="c"/></layout>';
        $document = new DOMDocument();
        $document->loadXML($xml);

        (new DropBodyAttributes())->apply($document);

        self::assertSame(1, $document->getElementsByTagName('container')->length);
    }
}
