<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit;

use DOMDocument;
use DOMXPath;
use Nebula\LayoutStrip\Model\Strategy\DropBodyAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DiConfigTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function swaggerModules(): array
    {
        return [
            'Swagger' => ['Magento_Swagger'],
            'SwaggerWebapi' => ['Magento_SwaggerWebapi'],
            'SwaggerWebapiAsync' => ['Magento_SwaggerWebapiAsync'],
        ];
    }

    #[DataProvider('swaggerModules')]
    public function testSwaggerPageLayoutPassesThroughUntouched(string $module): void
    {
        $document = new DOMDocument();
        $document->load(dirname(__DIR__, 2) . '/etc/di.xml');
        $xpath = new DOMXPath($document);
        $query = sprintf(
            '//type[@name="Nebula\LayoutStrip\Model\StripRules"]/arguments/argument[@name="excludedFiles"]'
            . '/item[@name="%s"]/item[@name="swagger_index_index.xml"]',
            $module
        );

        $items = $xpath->query($query);

        self::assertNotFalse($items);
        self::assertSame(1, $items->length);
        self::assertSame('true', trim((string) $items->item(0)?->textContent));
    }

    public function testEmailLayoutsOfEveryModulePassThroughUntouched(): void
    {
        $document = new DOMDocument();
        $document->load(dirname(__DIR__, 2) . '/etc/di.xml');
        $xpath = new DOMXPath($document);

        $items = $xpath->query(
            '//type[@name="Nebula\LayoutStrip\Model\StripRules"]/arguments/argument[@name="excludedFilePatterns"]'
            . '/item[@name="*_email_*.xml"]'
        );

        self::assertNotFalse($items);
        self::assertSame(1, $items->length);
        self::assertSame('true', trim((string) $items->item(0)?->textContent));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function robotsBlocks(): array
    {
        return [
            'Robots' => ['Magento_Robots', 'robotsData'],
            'Sitemap' => ['Magento_Sitemap', 'sitemapRobotsLinks'],
        ];
    }

    #[DataProvider('robotsBlocks')]
    public function testRobotsTxtBlocksSurviveTheStrip(string $module, string $block): void
    {
        $document = new DOMDocument();
        $document->load(dirname(__DIR__, 2) . '/etc/di.xml');
        $xpath = new DOMXPath($document);
        $query = sprintf(
            '//type[@name="Nebula\LayoutStrip\Model\StripRules"]/arguments/argument[@name="keptBlocks"]'
            . '/item[@name="%s"]/item[@name="robots_index_index.xml"]/item[@name="%s"]',
            $module,
            $block
        );

        $items = $xpath->query($query);

        self::assertNotFalse($items);
        self::assertSame(1, $items->length);
        self::assertSame('true', trim((string) $items->item(0)?->textContent));
    }

    public function testProductViewDropsBodyAttributes(): void
    {
        $document = new DOMDocument();
        $document->load(dirname(__DIR__, 2) . '/etc/di.xml');
        $xpath = new DOMXPath($document);
        $query = '//type[@name="Nebula\LayoutStrip\Model\StripRules"]/arguments/argument[@name="strategies"]'
            . '/item[@name="Magento_Catalog"]/item[@name="catalog_product_view.xml"]';

        $items = $xpath->query($query);

        self::assertNotFalse($items);
        self::assertSame(1, $items->length);
        self::assertSame(DropBodyAttributes::class, trim((string) $items->item(0)?->textContent));
    }
}
