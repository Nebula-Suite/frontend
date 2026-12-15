<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use DOMDocument;
use Nebula\LayoutStrip\Api\LayoutDomStrategyInterface;
use Nebula\LayoutStrip\Model\StripRules;
use Nebula\LayoutStrip\Test\Unit\Stub\TestRuleProvider;
use PHPUnit\Framework\TestCase;

class StripRulesTest extends TestCase
{
    public function testFalseEntriesAreIgnored(): void
    {
        $rules = new StripRules(
            ['Magento_A' => ['on.xml' => true, 'off.xml' => false, 'str.xml' => 'false']],
            ['Magento_A' => ['on.xml' => ['kept' => true, 'switched.off' => false], 'off.xml' => false]],
            ['Magento_A' => ['off.xml' => false]]
        );

        self::assertTrue($rules->isExcluded('Magento_A', 'on.xml'));
        self::assertFalse($rules->isExcluded('Magento_A', 'off.xml'));
        self::assertFalse($rules->isExcluded('Magento_A', 'str.xml'));
        self::assertFalse($rules->isExcluded('Magento_B', 'on.xml'));
        self::assertSame(['kept' => true], $rules->getKeptBlocks('Magento_A', 'on.xml'));
        self::assertSame([], $rules->getKeptBlocks('Magento_A', 'off.xml'));
        self::assertNull($rules->getStrategy('Magento_A', 'off.xml'));
    }

    public function testFilePatternExcludesFilesOfUndeclaredModules(): void
    {
        $rules = new StripRules([], [], [], ['*_email_*.xml' => true]);

        self::assertTrue($rules->isExcluded('Vendor_Module', 'foo_email_bar.xml'));
        self::assertTrue($rules->isExcluded('Magento_Sales', 'sales_email_order_items.xml'));
        self::assertFalse($rules->isExcluded('Vendor_Module', 'foo_bar.xml'));
        self::assertFalse($rules->isExcluded('Magento_ProductAlert', 'productalert_unsubscribe_email.xml'));
    }

    public function testFilePatternSwitchedOffIsIgnored(): void
    {
        $rules = new StripRules(
            ['Magento_Sales' => ['sales_email_order_items.xml' => true]],
            [],
            [],
            ['*_email_*.xml' => 'false']
        );

        self::assertFalse($rules->isExcluded('Vendor_Module', 'foo_email_bar.xml'));
        self::assertTrue($rules->isExcluded('Magento_Sales', 'sales_email_order_items.xml'));
    }

    public function testAllKeptBlocksSpanModulesAndFiles(): void
    {
        $rules = new StripRules([], [
            'Magento_A' => ['a.xml' => ['one' => true]],
            'Magento_B' => ['b.xml' => ['two' => true, 'three' => false]],
        ]);

        self::assertSame(['one' => true, 'two' => true], $rules->getAllKeptBlocks());
    }

    public function testKeptBlockDeclarationsSkipSwitchedOffEntries(): void
    {
        $rules = new StripRules([], [
            'Magento_A' => ['a.xml' => ['one' => true, 'two' => 'false']],
            'Magento_B' => ['b.xml' => ['three' => false], 'c.xml' => false],
        ]);

        self::assertSame(['Magento_A' => ['a.xml' => ['one' => true]]], $rules->getKeptBlockDeclarations());
    }

    public function testFingerprintChangesWithRules(): void
    {
        $strategy = new class implements LayoutDomStrategyInterface {
            public function apply(DOMDocument $document): DOMDocument
            {
                return $document;
            }
        };
        $plain = new StripRules();
        $kept = new StripRules([], ['Magento_A' => ['a.xml' => ['one' => true]]]);
        $withStrategy = new StripRules([], [], ['Magento_A' => ['a.xml' => $strategy]]);

        self::assertSame($strategy, $withStrategy->getStrategy('Magento_A', 'a.xml'));
        self::assertNotSame($plain->fingerprint('Magento_A', 'a.xml'), $kept->fingerprint('Magento_A', 'a.xml'));
        self::assertNotSame($plain->fingerprint('Magento_A', 'a.xml'), $withStrategy->fingerprint('Magento_A', 'a.xml'));
    }

    public function testKeptBlocksAnywhereApplyToEveryFileAndAreOffByDefault(): void
    {
        $plain = new StripRules([], ['Magento_A' => ['a.xml' => ['one' => true]]]);
        $rules = new StripRules(
            [],
            ['Magento_A' => ['a.xml' => ['one' => true]]],
            keptBlocksAnywhere: ['price.render' => true, 'switched.off' => 'false']
        );

        self::assertSame([], $plain->getKeptBlocks('Magento_B', 'b.xml'));
        self::assertSame(['one' => true, 'price.render' => true], $rules->getKeptBlocks('Magento_A', 'a.xml'));
        self::assertSame(['price.render' => true], $rules->getKeptBlocks('Magento_B', 'b.xml'));
        self::assertSame(['one' => true, 'price.render' => true], $rules->getAllKeptBlocks());
        self::assertNotSame($plain->fingerprint('Magento_B', 'b.xml'), $rules->fingerprint('Magento_B', 'b.xml'));
    }

    public function testDeclaredKeptBlocksLeaveOutThoseKeptAnywhere(): void
    {
        $rules = new StripRules(
            [],
            ['Magento_A' => ['a.xml' => ['one' => true]]],
            keptBlocksAnywhere: ['price.render' => true]
        );

        self::assertSame(['one' => true], $rules->getDeclaredKeptBlocks('Magento_A', 'a.xml'));
        self::assertSame([], $rules->getDeclaredKeptBlocks('Magento_B', 'b.xml'));
    }

    public function testShellAttributesAreOptInPerFileOrBlock(): void
    {
        $plain = new StripRules();
        $rules = new StripRules(keptShellAttributes: [
            'Magento_A' => ['file.xml' => true, 'blocks.xml' => ['swapped' => true, 'off' => false], 'off.xml' => 'false'],
        ]);

        self::assertSame([], $plain->getShellAttributeBlocks('Magento_A', 'file.xml'));
        self::assertTrue($rules->getShellAttributeBlocks('Magento_A', 'file.xml'));
        self::assertSame(['swapped' => true], $rules->getShellAttributeBlocks('Magento_A', 'blocks.xml'));
        self::assertSame([], $rules->getShellAttributeBlocks('Magento_A', 'off.xml'));
        self::assertSame([], $rules->getShellAttributeBlocks('Magento_B', 'file.xml'));
        self::assertNotSame($plain->fingerprint('Magento_A', 'file.xml'), $rules->fingerprint('Magento_A', 'file.xml'));
        self::assertNotSame($rules->fingerprint('Magento_A', 'file.xml'), $rules->fingerprint('Magento_A', 'blocks.xml'));
    }

    public function testModeDefaultsToStripAndIgnoresUnknownOrDisabledValues(): void
    {
        $rules = new StripRules(moduleModes: [
            'Vendor_Pass' => 'pass',
            'Vendor_Assets' => 'assetsOnly',
            'Vendor_Odd' => 'bogus',
            'Vendor_Off' => false,
        ]);

        self::assertSame('strip', $rules->getMode('Vendor_None'));
        self::assertSame('pass', $rules->getMode('Vendor_Pass'));
        self::assertSame('assetsOnly', $rules->getMode('Vendor_Assets'));
        self::assertSame('strip', $rules->getMode('Vendor_Odd'));
        self::assertSame('strip', $rules->getMode('Vendor_Off'));
    }

    public function testPassModeExcludesEveryFileOfTheModule(): void
    {
        $rules = new StripRules(moduleModes: ['Vendor_Pass' => 'pass', 'Vendor_Assets' => 'assetsOnly']);

        self::assertTrue($rules->isExcluded('Vendor_Pass', 'any.xml'));
        self::assertFalse($rules->isExcluded('Vendor_Assets', 'any.xml'));
        self::assertFalse($rules->isExcluded('Vendor_Other', 'any.xml'));
    }

    public function testThemeRulesLayerOverTheGlobalRulesOnlyForThatTheme(): void
    {
        $rules = new StripRules(
            keptBlocks: ['Magento_A' => ['a.xml' => ['one' => true]]],
            themeRules: ['Shop/Skin' => ['keptBlocks' => ['Magento_A' => ['a.xml' => ['two' => true]]]]]
        );

        self::assertSame(['one' => true], $rules->getKeptBlocks('Magento_A', 'a.xml'));
        self::assertSame(['one' => true], $rules->getKeptBlocks('Magento_A', 'a.xml', ['Nebula/Storefront']));
        self::assertSame(
            ['one' => true, 'two' => true],
            $rules->getKeptBlocks('Magento_A', 'a.xml', ['Nebula/Storefront', 'Shop/Skin'])
        );
    }

    public function testChildThemeOverridesItsParent(): void
    {
        $rules = new StripRules(
            moduleModes: ['Vendor_M' => 'assetsOnly'],
            themeRules: [
                'Shop/Parent' => [
                    'excludedFiles' => ['Vendor_M' => ['x.xml' => true]],
                    'keptBlocks' => ['Vendor_M' => ['y.xml' => ['kept' => true]]],
                    'moduleModes' => ['Vendor_M' => 'pass'],
                ],
                'Shop/Child' => [
                    'excludedFiles' => ['Vendor_M' => ['x.xml' => false]],
                    'keptBlocks' => ['Vendor_M' => ['y.xml' => ['kept' => false, 'child' => true]]],
                    'moduleModes' => ['Vendor_M' => 'strip'],
                ],
            ]
        );
        $parent = ['Shop/Parent'];
        $child = ['Shop/Parent', 'Shop/Child'];

        self::assertTrue($rules->isExcluded('Vendor_M', 'x.xml', $parent));
        self::assertSame('pass', $rules->getMode('Vendor_M', $parent));
        self::assertSame(['kept' => true], $rules->getKeptBlocks('Vendor_M', 'y.xml', $parent));

        self::assertFalse($rules->isExcluded('Vendor_M', 'x.xml', $child));
        self::assertSame('strip', $rules->getMode('Vendor_M', $child));
        self::assertSame(['child' => true], $rules->getKeptBlocks('Vendor_M', 'y.xml', $child));
        self::assertSame(['child' => true], $rules->getAllKeptBlocks($child));
        self::assertSame(['Vendor_M' => ['y.xml' => ['child' => true]]], $rules->getKeptBlockDeclarations($child));
    }

    public function testFingerprintDiffersPerModeAndPerThemeRules(): void
    {
        $rules = new StripRules(
            moduleModes: ['Vendor_M' => 'assetsOnly'],
            themeRules: ['Shop/Skin' => ['keptBlocks' => ['Vendor_M' => ['a.xml' => ['one' => true]]]]]
        );
        $plain = new StripRules();

        self::assertNotSame($plain->fingerprint('Vendor_M', 'a.xml'), $rules->fingerprint('Vendor_M', 'a.xml'));
        self::assertNotSame(
            $rules->fingerprint('Vendor_M', 'a.xml'),
            $rules->fingerprint('Vendor_M', 'a.xml', ['Shop/Skin'])
        );
    }

    public function testProviderRulesLayerOverDiXmlRules(): void
    {
        $rules = new StripRules(
            ['Magento_A' => ['a.xml' => true]],
            ['Magento_A' => ['a.xml' => ['di.block' => true, 'off.block' => true]]],
            [],
            [],
            [],
            [],
            [],
            [],
            ['pay' => new TestRuleProvider([
                'excludedFiles' => ['Magento_A' => ['a.xml' => false, 'b.xml' => true]],
                'keptBlocks' => ['Magento_A' => ['a.xml' => ['pay.block' => true, 'off.block' => false]]],
                'keptBlocksAnywhere' => ['anywhere.block' => true],
                'moduleModes' => ['Magento_P' => 'pass'],
            ])]
        );

        self::assertFalse($rules->isExcluded('Magento_A', 'a.xml'));
        self::assertTrue($rules->isExcluded('Magento_A', 'b.xml'));
        self::assertTrue($rules->isExcluded('Magento_P', 'any.xml'));
        self::assertSame(
            ['di.block' => true, 'pay.block' => true, 'anywhere.block' => true],
            $rules->getKeptBlocks('Magento_A', 'a.xml')
        );
    }

    public function testProvidersLayerInKeyOrderAndIgnoreUnknownKeys(): void
    {
        $rules = new StripRules([], [], [], [], [], [], [], [], [
            'b' => new TestRuleProvider(['keptBlocksAnywhere' => ['one' => false, 'two' => true]]),
            'a' => new TestRuleProvider(['keptBlocksAnywhere' => ['one' => true], 'strategies' => ['x' => 'y']]),
            'c' => 'not a provider',
        ]);

        self::assertSame(['two' => true], $rules->getKeptBlocks('Magento_A', 'a.xml'));
        self::assertNull($rules->getStrategy('x', 'y'));
    }

    public function testProviderThemeRulesLayerOverTheLineage(): void
    {
        $rules = new StripRules([], [], [], [], [], [], [], [], [
            'pay' => new TestRuleProvider(['themeRules' => ['Child/Theme' => ['keptBlocksAnywhere' => ['child.block' => true]]]]),
        ]);

        self::assertSame([], $rules->getKeptBlocks('Magento_A', 'a.xml', ['Parent/Theme']));
        self::assertSame(
            ['child.block' => true],
            $rules->getKeptBlocks('Magento_A', 'a.xml', ['Parent/Theme', 'Child/Theme'])
        );
    }

    public function testProviderRulesChangeTheFingerprint(): void
    {
        $plain = new StripRules();
        $provided = new StripRules([], [], [], [], [], [], [], [], [
            'pay' => new TestRuleProvider(['keptBlocks' => ['Magento_A' => ['a.xml' => ['pay.block' => true]]]]),
        ]);

        self::assertNotSame($plain->fingerprint('Magento_A', 'a.xml'), $provided->fingerprint('Magento_A', 'a.xml'));
    }
}
