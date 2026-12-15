<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Console\Command;

use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Nebula\LayoutStrip\Console\Command\Lint;
use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\StorefrontThemeMatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class LintTest extends TestCase
{
    public function testCleanModulesExitZero(): void
    {
        $tester = $this->lintFixture('clean');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('clean', $tester->getDisplay());
    }

    public function testBrokenModulesExitNonZero(): void
    {
        $tester = $this->lintFixture('parent-dropped');

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('[parent-dropped]', $tester->getDisplay());
    }

    public function testDisabledModuleIsNotLinted(): void
    {
        $tester = $this->lintFixture('parent-dropped', []);

        self::assertSame(0, $tester->getStatusCode());
    }

    public function testQualifyingThemeIsLintedWithItsRules(): void
    {
        $tester = $this->lintFixture('theme-mode', ['Vendor_Mod'], ['Vendor/Strict' => true, 'Vendor/Other' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Theme Vendor/Strict: ', $tester->getDisplay());
    }

    public function testThemeThatDoesNotQualifyIsNotLinted(): void
    {
        $tester = $this->lintFixture('theme-mode', ['Vendor_Mod'], ['Vendor/Strict' => false]);

        self::assertSame(0, $tester->getStatusCode());
    }

    /**
     * @param string $fixture
     * @param list<string> $enabled
     * @param array<string, bool> $themes Theme code => qualifies
     * @return CommandTester
     */
    private function lintFixture(string $fixture, array $enabled = ['Vendor_Mod'], array $themes = []): CommandTester
    {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturn([
            'Vendor_Mod' => __DIR__ . '/../../_files/lint/' . $fixture . '/Vendor_Mod',
        ]);
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($enabled);
        $entries = [];
        foreach ($themes as $code => $qualifies) {
            $theme = $this->createStub(ThemeInterface::class);
            $theme->method('getCode')->willReturn($code);
            $theme->method('getParentTheme')->willReturn(null);
            $entries[$code] = ['theme' => $theme, 'qualifies' => $qualifies];
        }
        $themeList = $this->createStub(FrontendThemeList::class);
        $themeList->method('getThemes')->willReturn($entries);
        $tester = new CommandTester(new Lint($registrar, $moduleList, $themeList, new StorefrontThemeMatcher()));
        $tester->execute([]);

        return $tester;
    }
}
