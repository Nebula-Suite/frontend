<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Nebula\LayoutStrip\Model\SurvivalReport;
use PHPUnit\Framework\TestCase;

class SurvivalReportTest extends TestCase
{
    private const SOURCE = '<?xml version="1.0"?>'
        . '<page><body><referenceContainer name="content">'
        . '<block class="A" name="zeta"/><block class="B" name="alpha"><block class="C" name="alpha.child"/></block>'
        . '<block class="D"/></referenceContainer>'
        . '<referenceBlock name="product.price.render.default"><arguments/></referenceBlock></body></page>';

    private const GENERATED = '<?xml version="1.0"?>'
        . '<page><body><referenceContainer name="content"><block class="B" name="alpha">'
        . '<block class="C" name="alpha.child"/></block></referenceContainer></body></page>';

    public function testJsonShapeIsStableAndSorted(): void
    {
        $report = new SurvivalReport();
        $report->addStripped('Nebula/Storefront', 'Magento_Catalog', 'default.xml', self::SOURCE, self::GENERATED, [
            'alpha' => true,
            'product.price.render.default' => true,
            'gone.block' => true,
        ]);
        $report->addExcluded('Nebula/Storefront', 'Magento_Catalog', 'catalog_product_prices.xml');
        $report->addMissing('Nebula/Storefront', 'Magento_Robots', 'robots_index_index.xml', ['robotsData' => true]);

        $expected = <<<'JSON'
        {
            "version": 2,
            "ruleSchemaVersion": 1,
            "themes": {
                "Nebula/Storefront": {
                    "Magento_Catalog": {
                        "catalog_product_prices.xml": {
                            "status": "excluded",
                            "dropped": [],
                            "kept": [],
                            "stale": []
                        },
                        "default.xml": {
                            "status": "stripped",
                            "dropped": [
                                "zeta"
                            ],
                            "kept": [
                                "alpha",
                                "alpha.child"
                            ],
                            "stale": [
                                "gone.block"
                            ]
                        }
                    },
                    "Magento_Robots": {
                        "robots_index_index.xml": {
                            "status": "missing",
                            "dropped": [],
                            "kept": [],
                            "stale": [
                                "robotsData"
                            ]
                        }
                    }
                }
            }
        }

        JSON;

        self::assertSame($expected, $report->toJson());
    }

    public function testFileCollectedTwiceMergesIntoOneEntry(): void
    {
        $report = new SurvivalReport();
        $report->addStripped('T', 'M', 'default.xml', '<page><body><block name="a"/></body></page>', '<page/>', []);
        $report->addStripped('T', 'M', 'default.xml', '<page><body><block name="b"/></body></page>', '<page/>', []);

        self::assertSame(['a', 'b'], $report->toArray()['themes']['T']['M']['default.xml']['dropped']);
        self::assertTrue($report->has('T', 'M', 'default.xml'));
        self::assertFalse($report->has('T', 'M', 'other.xml'));
    }

    public function testDeclarationIsStaleOnlyWhenNoCopyNamesTheBlock(): void
    {
        $report = new SurvivalReport();
        $report->addStripped('T', 'M', 'default.xml', '<page><body/></page>', '<page/>', ['kept' => true]);
        $report->addStripped('T', 'M', 'default.xml', '<page><body><block name="kept"/></body></page>', '<page/>', ['kept' => true]);

        self::assertSame([], $report->toArray()['themes']['T']['M']['default.xml']['stale']);
    }

    public function testEmptyReportKeepsThemesAnObject(): void
    {
        self::assertSame("{\n    \"version\": 2,\n    \"ruleSchemaVersion\": 1,\n    \"themes\": {}\n}\n", (new SurvivalReport())->toJson());
    }

    public function testUnparsableXmlReportsNoNames(): void
    {
        $report = new SurvivalReport();
        $report->addStripped('T', 'M', 'broken.xml', '<page', '<page', ['x' => true]);

        $entry = $report->toArray()['themes']['T']['M']['broken.xml'];
        self::assertSame([], $entry['dropped']);
        self::assertSame(['x'], $entry['stale']);
    }
}
