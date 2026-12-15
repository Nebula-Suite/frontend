<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit\Setup\Migration;

use Nebula\StorefrontCore\Setup\Migration\LegacyNames;
use Nebula\StorefrontCore\Setup\Patch\Data\AddBundleLayoutAttribute;
use PHPUnit\Framework\TestCase;

class LegacyNamesTest extends TestCase
{
    private const NEW_PATCHES = ['MigrateNftNames.php'];

    public function testAPatchAliasIsItsNameBeforeTheRename(): void
    {
        $this->assertSame(
            'Nebula\\NftCore\\Setup\\Patch\\Data\\AddBundleLayoutAttribute',
            LegacyNames::patchAlias(AddBundleLayoutAttribute::class)
        );
    }

    /**
     * Without the alias, an upgraded install runs the patch a second time under its new name.
     */
    public function testEveryPatchFromBeforeTheRenameCarriesItsAlias(): void
    {
        $patches = glob(dirname(__DIR__, 4) . '/Setup/Patch/*/*.php') ?: [];
        $this->assertNotEmpty($patches);

        foreach ($patches as $file) {
            if (in_array(basename($file), self::NEW_PATCHES, true)) {
                continue;
            }
            $this->assertStringContainsString(
                'return [LegacyNames::patchAlias(self::class)];',
                (string) file_get_contents($file),
                basename($file)
            );
        }
    }

    public function testStoredTextPairsCoverEscapedClassNamesAndModuleNames(): void
    {
        $this->assertSame(
            'Nebula\\\\StorefrontPromotionsCalendar\\\\Block Nebula_StorefrontPro::a.phtml',
            strtr('Nebula\\\\NftPromotionsCalendar\\\\Block Nebula_NftPro::a.phtml', LegacyNames::textPairs())
        );
    }
}
