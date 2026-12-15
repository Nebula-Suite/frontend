<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use DOMDocument;
use DOMXPath;
use Nebula\LayoutStrip\Model\ElementIndex;
use Nebula\LayoutStrip\Model\LayoutXmlStripper;
use PHPUnit\Framework\TestCase;

/**
 * One test per row of the instruction table in the behaviour spec, plus kept blocks and edge cases.
 */
class LayoutXmlStripperTest extends TestCase
{
    private const NS = 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
        . ' xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd"';

    public function testUpdateHandleIsKept(): void
    {
        $xpath = $this->strip('<update handle="customer_account"/><body><update handle="other"/></body>');

        self::assertSame(1, $xpath->query('/page/update[@handle="customer_account"]')->length);
        self::assertSame(1, $xpath->query('/page/body/update[@handle="other"]')->length);
    }

    public function testContainerIsKeptWithAttributesAndChildContainers(): void
    {
        $xpath = $this->strip(
            '<body><container name="outer" label="Outer" htmlTag="div" htmlClass="wrap">'
            . '<container name="inner" htmlTag="section"/>'
            . '<block class="Foo" name="in.outer"/>'
            . '</container></body>'
        );

        $outer = $xpath->query('/page/body/container[@name="outer"]')->item(0);
        self::assertNotNull($outer);
        self::assertSame('Outer', $outer->getAttribute('label'));
        self::assertSame('div', $outer->getAttribute('htmlTag'));
        self::assertSame('wrap', $outer->getAttribute('htmlClass'));
        self::assertSame(1, $xpath->query('container[@name="inner"][@htmlTag="section"]', $outer)->length);
        self::assertSame(0, $xpath->query('//block')->length);
    }

    public function testBlockIsDroppedWithChildrenArgumentsAndActions(): void
    {
        $xpath = $this->strip(
            '<body><block class="Foo" name="parent" template="Magento_Foo::a.phtml">'
            . '<arguments><argument name="x" xsi:type="string">y</argument></arguments>'
            . '<action method="setTitle"><argument name="t" xsi:type="string">T</argument></action>'
            . '<block class="Foo" name="child"/>'
            . '<container name="inside.block"/>'
            . '</block></body>'
        );

        self::assertSame(0, $xpath->query('//block | //arguments | //action | //container')->length);
        self::assertSame(1, $xpath->query('/page/body')->length);
    }

    public function testReferencesDropInstructionsTargetingDroppedBlocksAndKeepContainerOnlyChanges(): void
    {
        $xpath = $this->strip(
            '<body>'
            . '<referenceBlock name="dropped.block"><arguments><argument name="a" xsi:type="string">b</argument>'
            . '</arguments><block class="Foo" name="added"/></referenceBlock>'
            . '<referenceContainer name="content"><block class="Foo" name="only.block"/></referenceContainer>'
            . '<referenceContainer name="main"><container name="added.container"/>'
            . '<block class="Foo" name="mixed.block"/></referenceContainer>'
            . '<referenceContainer name="footer" htmlClass="footer-wrap"/>'
            . '<referenceContainer name="sidebar" display="false"/>'
            . '</body>',
            [],
            new ElementIndex(['content' => true, 'main' => true, 'footer' => true, 'sidebar' => true])
        );

        self::assertSame(0, $xpath->query('//referenceBlock')->length);
        self::assertSame(0, $xpath->query('//referenceContainer[@name="content"]')->length);
        self::assertSame(1, $xpath->query('//referenceContainer[@name="main"]/container[@name="added.container"]')->length);
        self::assertSame(0, $xpath->query('//block')->length);
        self::assertSame(1, $xpath->query('//referenceContainer[@name="footer"][@htmlClass="footer-wrap"]')->length);
        self::assertSame(1, $xpath->query('//referenceContainer[@name="sidebar"][@display="false"]')->length);
    }

    public function testMoveIsKeptOnlyBetweenContainers(): void
    {
        $index = new ElementIndex(
            ['header' => true, 'footer' => true],
            ['logo' => true, 'minicart' => true]
        );
        $xpath = $this->strip(
            '<body>'
            . '<move element="header" destination="footer"/>'
            . '<move element="logo" destination="footer"/>'
            . '<move element="header" destination="minicart"/>'
            . '<move element="footer" destination="theme.declared.container"/>'
            . '<move element="unknown.element" destination="footer"/>'
            . '</body>',
            [],
            $index
        );

        self::assertSame(1, $xpath->query('//move[@element="header"][@destination="footer"]')->length);
        self::assertSame(1, $xpath->query('//move[@element="footer"][@destination="theme.declared.container"]')->length);
        self::assertSame(2, $xpath->query('//move')->length);
    }

    public function testRemoveInstructionsAreKept(): void
    {
        $xpath = $this->strip(
            '<body>'
            . '<remove name="some.element"/>'
            . '<referenceBlock name="gone" remove="true" display="true"><block class="Foo" name="x"/></referenceBlock>'
            . '<referenceContainer name="gone.container" remove="true"/>'
            . '<container name="c"><remove name="nested.remove"/></container>'
            . '</body>'
        );

        self::assertSame(1, $xpath->query('/page/body/remove[@name="some.element"]')->length);
        $shell = $xpath->query('//referenceBlock[@name="gone"]')->item(0);
        self::assertNotNull($shell);
        self::assertSame('true', $shell->getAttribute('remove'));
        self::assertFalse($shell->hasAttribute('display'));
        self::assertSame(0, $shell->childNodes->length);
        self::assertSame(1, $xpath->query('//referenceContainer[@name="gone.container"][@remove="true"]')->length);
        self::assertSame(1, $xpath->query('//container[@name="c"]/remove[@name="nested.remove"]')->length);
    }

    public function testHeadAssetsAreDroppedTitleAndMetaKept(): void
    {
        $xpath = $this->strip(
            '<head>'
            . '<title>Shop</title>'
            . '<meta name="description" content="d"/>'
            . '<attribute name="prefix" value="og: http://ogp.me/ns#"/>'
            . '<remove src="legacy.css"/>'
            . '<css src="Magento_Foo::css/a.css"/>'
            . '<script src="Magento_Foo::js/a.js"/>'
            . '<link src="Magento_Foo::js/b.js"/>'
            . '<font src="fonts/x"/>'
            . '</head>'
        );

        self::assertSame(1, $xpath->query('/page/head/title')->length);
        self::assertSame(1, $xpath->query('/page/head/meta[@name="description"]')->length);
        self::assertSame(1, $xpath->query('/page/head/attribute[@name="prefix"]')->length);
        self::assertSame(1, $xpath->query('/page/head/remove[@src="legacy.css"]')->length);
        self::assertSame(0, $xpath->query('//css | //script | //link | //font')->length);
    }

    public function testBodyAttributeIsKept(): void
    {
        $xpath = $this->strip('<body><attribute name="class" value="page-products"/></body>');

        self::assertSame(1, $xpath->query('/page/body/attribute[@name="class"][@value="page-products"]')->length);
    }

    public function testHtmlAttributesAndPageLayoutAreKept(): void
    {
        $xpath = $this->strip('<html><attribute name="lang" value="nl"/></html>', [], null, ' layout="2columns-left"');

        self::assertSame('2columns-left', $xpath->query('/page')->item(0)?->getAttribute('layout'));
        self::assertSame(1, $xpath->query('/page/html/attribute[@name="lang"][@value="nl"]')->length);
    }

    public function testUiComponentAndUnknownElementsAreDropped(): void
    {
        $xpath = $this->strip(
            '<body><uiComponent name="listing"/><container name="c"><uiComponent name="inner"/></container>'
            . '<somethingNew name="x"/></body><unknownTopLevel/>'
        );

        self::assertSame(0, $xpath->query('//uiComponent | //somethingNew | //unknownTopLevel')->length);
        self::assertSame(1, $xpath->query('//container[@name="c"]')->length);
    }

    public function testKeptBlockSurvivesWithChildren(): void
    {
        $xpath = $this->strip(
            '<body><referenceContainer name="content">'
            . '<block class="Foo" name="config.carrier"><arguments><argument name="a" xsi:type="string">b</argument>'
            . '</arguments><block class="Foo" name="nested"/></block>'
            . '<block class="Foo" name="dropped"/>'
            . '</referenceContainer></body>',
            ['config.carrier' => true]
        );

        self::assertSame(1, $xpath->query('//referenceContainer[@name="content"]/block[@name="config.carrier"]/arguments')->length);
        self::assertSame(1, $xpath->query('//block[@name="config.carrier"]/block[@name="nested"]')->length);
        self::assertSame(0, $xpath->query('//block[@name="dropped"]')->length);
    }

    public function testReferenceBlockKeptWholeOrAsCarrierShell(): void
    {
        $xpath = $this->strip(
            '<body>'
            . '<referenceBlock name="kept.target" template="x.phtml"><arguments/></referenceBlock>'
            . '<referenceBlock name="dropped.target" template="y.phtml">'
            . '<block class="Foo" name="kept.child"/><block class="Foo" name="dropped.child"/><arguments/>'
            . '</referenceBlock>'
            . '</body>',
            ['kept.target' => true, 'kept.child' => true]
        );

        self::assertSame(1, $xpath->query('//referenceBlock[@name="kept.target"][@template="x.phtml"]/arguments')->length);
        $shell = $xpath->query('//referenceBlock[@name="dropped.target"]')->item(0);
        self::assertNotNull($shell);
        self::assertFalse($shell->hasAttribute('template'));
        self::assertSame(1, $xpath->query('block[@name="kept.child"]', $shell)->length);
        self::assertSame(1, $xpath->query('*', $shell)->length);
    }

    public function testReferenceBlockDropsClassAndTemplateByDefault(): void
    {
        $xpath = $this->strip(
            '<body><referenceBlock name="swapped" class="Vendor\\Block" template="Vendor_Module::a.phtml">'
            . '<arguments/></referenceBlock></body>'
        );

        self::assertSame(0, $xpath->query('//referenceBlock')->length);
    }

    public function testOptedInReferenceBlockKeepsClassAndTemplateAsShell(): void
    {
        $xpath = $this->strip(
            '<body>'
            . '<referenceBlock name="swapped" class="Vendor\\Block" template="Vendor_Module::a.phtml" display="false">'
            . '<arguments/><block class="Foo" name="dropped.child"/></referenceBlock>'
            . '<referenceBlock name="template.only" template="Vendor_Module::b.phtml"/>'
            . '<referenceBlock name="not.opted" template="Vendor_Module::c.phtml"/>'
            . '<referenceBlock name="nothing.to.keep"><arguments/></referenceBlock>'
            . '</body>',
            [],
            null,
            '',
            ['swapped' => true, 'template.only' => true, 'nothing.to.keep' => true]
        );

        $shell = $xpath->query('//referenceBlock[@name="swapped"]')->item(0);
        self::assertNotNull($shell);
        self::assertSame('Vendor\\Block', $shell->getAttribute('class'));
        self::assertSame('Vendor_Module::a.phtml', $shell->getAttribute('template'));
        self::assertFalse($shell->hasAttribute('display'));
        self::assertSame(0, $xpath->query('*', $shell)->length);
        $templateOnly = $xpath->query('//referenceBlock[@name="template.only"]')->item(0);
        self::assertNotNull($templateOnly);
        self::assertFalse($templateOnly->hasAttribute('class'));
        self::assertSame(0, $xpath->query('//referenceBlock[@name="not.opted"]')->length);
        self::assertSame(0, $xpath->query('//referenceBlock[@name="nothing.to.keep"]')->length);
    }

    public function testFileWideShellAttributesApplyToEveryReferenceAndCarrier(): void
    {
        $xpath = $this->strip(
            '<body>'
            . '<referenceBlock name="one" template="a.phtml"/>'
            . '<referenceBlock name="two" class="Foo" template="b.phtml"><block class="Foo" name="kept.child"/></referenceBlock>'
            . '<referenceBlock name="gone" remove="true" template="c.phtml"/>'
            . '</body>',
            ['kept.child' => true],
            null,
            '',
            true
        );

        self::assertSame(1, $xpath->query('//referenceBlock[@name="one"][@template="a.phtml"]')->length);
        self::assertSame(
            1,
            $xpath->query('//referenceBlock[@name="two"][@class="Foo"][@template="b.phtml"]/block[@name="kept.child"]')->length
        );
        self::assertFalse($xpath->query('//referenceBlock[@name="gone"]')->item(0)?->hasAttribute('template') ?? true);
    }

    public function testMoveOfKeptBlockIsKept(): void
    {
        $index = new ElementIndex(['footer' => true], ['carrier' => true, 'elsewhere' => true], ['elsewhere' => true]);
        $xpath = $this->strip(
            '<body><move element="carrier" destination="footer"/><move element="elsewhere" destination="footer"/></body>',
            ['carrier' => true],
            $index
        );

        self::assertSame(2, $xpath->query('//move')->length);
    }

    public function testLayoutRootChildrenAreTreatedAsBody(): void
    {
        $xml = '<?xml version="1.0"?>' . "\n"
            . '<layout xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/layout_generic.xsd">'
            . '<update handle="h"/><container name="root"><block class="Foo" name="b"/></container>'
            . '<referenceBlock name="r"/><uiComponent name="u"/>'
            . '</layout>';
        $xpath = $this->xpath((new LayoutXmlStripper())->strip($xml, [], new ElementIndex()));

        self::assertSame(1, $xpath->query('/layout/update')->length);
        self::assertSame(1, $xpath->query('/layout/container[@name="root"]')->length);
        self::assertSame(0, $xpath->query('//block | //referenceBlock | //uiComponent')->length);
    }

    public function testXmlDeclarationAndNamespacesArePreserved(): void
    {
        $result = (new LayoutXmlStripper())->strip($this->page('<body/>'), [], new ElementIndex());

        self::assertStringStartsWith('<?xml version="1.0"', $result);
        self::assertStringContainsString('xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"', $result);
        self::assertStringContainsString(
            'xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd"',
            $result
        );
    }

    public function testInvalidXmlIsReturnedUnchanged(): void
    {
        self::assertSame('<page><body>', (new LayoutXmlStripper())->strip('<page><body>', [], new ElementIndex()));
    }

    /**
     * @param string $inner
     * @param array<string, true> $kept
     * @param ElementIndex|null $index
     * @param string $pageAttributes
     * @return DOMXPath
     */
    private function strip(
        string $inner,
        array $kept = [],
        ?ElementIndex $index = null,
        string $pageAttributes = '',
        array|bool $shellAttributeBlocks = []
    ): DOMXPath {
        $result = (new LayoutXmlStripper())->strip(
            $this->page($inner, $pageAttributes),
            $kept,
            $index ?? new ElementIndex(),
            $shellAttributeBlocks
        );

        return $this->xpath($result);
    }

    /**
     * @param string $inner
     * @param string $pageAttributes
     * @return string
     */
    private function page(string $inner, string $pageAttributes = ''): string
    {
        return '<?xml version="1.0"?>' . "\n" . '<page ' . self::NS . $pageAttributes . '>' . $inner . '</page>';
    }

    /**
     * @param string $xml
     * @return DOMXPath
     */
    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xml));

        return new DOMXPath($document);
    }
}
