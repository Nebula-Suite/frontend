<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Nebula\LayoutStrip\Model\StripLint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StripLintTest extends TestCase
{
    public function testCleanFixturePasses(): void
    {
        self::assertSame([], $this->lint('clean'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function failingFixtures(): array
    {
        return [
            'rules in an area scoped di.xml' => ['area-scoped', StripLint::CHECK_AREA_SCOPE],
            'kept block under a dropped parent' => ['parent-dropped', StripLint::CHECK_PARENT_DROPPED],
            'rule for a module that is not installed' => ['unknown-module', StripLint::CHECK_UNKNOWN_MODULE],
            'referenceBlock swap on a kept block that is lost' => ['lost-swap', StripLint::CHECK_LOST_SWAP],
        ];
    }

    #[DataProvider('failingFixtures')]
    public function testFailingFixtureReportsOnlyItsCheck(string $fixture, string $check): void
    {
        $findings = $this->lint($fixture);

        self::assertNotSame([], $findings);
        self::assertSame([$check], array_values(array_unique(array_column($findings, 'check'))));
    }

    public function testOptionalModuleIsTolerated(): void
    {
        $dir = __DIR__ . '/../_files/lint/unknown-module/Vendor_Mod';

        self::assertSame([], (new StripLint(['Vendor_Mod' => $dir], ['Vendor_Missing']))->lint());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cleanFixtures(): array
    {
        return [
            'module in pass mode' => ['mode-pass'],
            'module in assetsOnly mode' => ['mode-assets-only'],
            'reference keeping its shell attributes' => ['shell-swap'],
            'parent kept anywhere' => ['kept-anywhere-parent'],
        ];
    }

    #[DataProvider('cleanFixtures')]
    public function testFixtureThatWouldFailWithoutItsRuleIsClean(string $fixture): void
    {
        self::assertSame([], $this->lint($fixture));
    }

    public function testChildThemeSwitchingOffAParentEntryIsCheckedPerTheme(): void
    {
        $themes = ['Vendor/Parent' => ['Vendor/Parent'], 'Vendor/Child' => ['Vendor/Parent', 'Vendor/Child']];

        self::assertSame([], $this->lint('theme-override'));
        self::assertSame(
            [[
                'check' => StripLint::CHECK_PARENT_DROPPED,
                'message' => 'Theme Vendor/Child: Vendor_Mod default.xml keeps block vendor.a, but its parent block vendor.wrap is dropped. Keep the parent too.',
            ]],
            $this->lint('theme-override', $themes)
        );
    }

    public function testThemeModeOverridesTheGlobalMode(): void
    {
        self::assertSame([], $this->lint('theme-mode', ['Vendor/Other' => ['Vendor/Other']]));

        $findings = $this->lint('theme-mode', ['Vendor/Strict' => ['Vendor/Strict']]);

        self::assertCount(1, $findings);
        self::assertSame(StripLint::CHECK_PARENT_DROPPED, $findings[0]['check']);
        self::assertStringStartsWith('Theme Vendor/Strict: ', $findings[0]['message']);
    }

    public function testThemeFindingSameAsGlobalIsReportedOnce(): void
    {
        $findings = $this->lint('parent-dropped', ['Vendor/Theme' => ['Vendor/Theme']]);

        self::assertCount(1, $findings);
        self::assertStringStartsNotWith('Theme ', $findings[0]['message']);
    }

    /**
     * @param string $fixture
     * @param array<string, list<string>> $themes
     * @return list<array{check: string, message: string}>
     */
    private function lint(string $fixture, array $themes = []): array
    {
        return (new StripLint(['Vendor_Mod' => __DIR__ . '/../_files/lint/' . $fixture . '/Vendor_Mod'], [], $themes))->lint();
    }
}
