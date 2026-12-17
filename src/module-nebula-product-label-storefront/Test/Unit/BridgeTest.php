<?php

declare(strict_types=1);

namespace Nebula\ProductLabelStorefront\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Reads files rather than loading the provider: an admin only tree has no nft-core, so loading it
 * here would fatal on the interface this module exists to keep out of the label module.
 */
class BridgeTest extends TestCase
{
    private const MODULE = __DIR__ . '/../..';

    public function testTheProviderIsRegisteredWithTheCardLabelPool(): void
    {
        $di = simplexml_load_file(self::MODULE . '/etc/di.xml');
        self::assertNotFalse($di);

        $items = $di->xpath('//type[@name="Nebula\StorefrontCore\Model\Card\CardLabels"]/arguments/argument[@name="providers"]/item');
        self::assertIsArray($items);
        self::assertSame('Nebula\ProductLabelStorefront\Model\CardLabelProvider', trim((string) ($items[0] ?? '')));
        self::assertFileExists(self::MODULE . '/Model/CardLabelProvider.php');
    }

    public function testTheModuleLoadsAfterTheModulesItBridges(): void
    {
        $module = simplexml_load_file(self::MODULE . '/etc/module.xml');
        self::assertNotFalse($module);

        $sequence = array_map('strval', $module->xpath('//sequence/module/@name') ?: []);
        self::assertContains('Nebula_ProductLabel', $sequence);
        self::assertContains('Nebula_StorefrontCore', $sequence);
    }

    public function testNoClassOfTheLabelModuleNamesStorefrontCore(): void
    {
        if (!is_dir(self::MODULE . '/../ProductLabel')) {
            self::markTestSkipped(
                'Needs nebula/module-product-label beside this module, as in the admin tree (code/Nebula/ProductLabel). '
                . 'The bridge lives in Nebula-Suite/frontend now and the label module in the admin repository.'
            );
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::MODULE . '/../ProductLabel', \FilesystemIterator::SKIP_DOTS));
        $offenders = [];
        foreach ($files as $file) {
            if (
                $file->getExtension() === 'php' && !str_contains($file->getPathname(), '/Test/')
                && str_contains((string) file_get_contents($file->getPathname()), 'Nebula\\StorefrontCore')
            ) {
                $offenders[] = $file->getFilename();
            }
        }
        $di = (string) file_get_contents(self::MODULE . '/../ProductLabel/etc/di.xml');

        self::assertSame([], $offenders);
        self::assertStringNotContainsString('Nebula\StorefrontCore', $di);
    }
}
