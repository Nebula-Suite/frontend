<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Filesystem;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\File\Factory as FileFactory;
use Nebula\LayoutStrip\Model\GeneratedFileStore;
use Nebula\LayoutStrip\Model\LayoutXmlStripper;
use Nebula\LayoutStrip\Model\ModuleLayoutStripper;
use Nebula\LayoutStrip\Model\StorefrontThemeMatcher;
use Nebula\LayoutStrip\Model\StripRules;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class ModuleLayoutStripperTest extends TestCase
{
    private const DEFAULT_XML = '<?xml version="1.0"?>' . "\n"
        . '<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
        . ' xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">'
        . '<head><css src="a.css"/><title>T</title></head>'
        . '<body><referenceContainer name="header"><block class="Foo" name="logo"/></referenceContainer>'
        . '<move element="footer" destination="header"/>'
        . '<move element="footer" destination="minicart"/></body></page>';

    private const DECLARING_XML = '<?xml version="1.0"?>'
        . '<page><body><container name="header"/><container name="footer"/>'
        . '<block class="Foo" name="minicart"/></body></page>';

    private string $tmp;

    /** @var list<File> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/layout-strip-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/src/frontend', 0777, true);
        mkdir($this->tmp . '/src/base', 0777, true);
        file_put_contents($this->tmp . '/src/frontend/default.xml', self::DEFAULT_XML);
        file_put_contents($this->tmp . '/src/base/declaring.xml', self::DECLARING_XML);
        $this->files = [
            new File($this->tmp . '/src/frontend/default.xml', 'Magento_Theme'),
            new File($this->tmp . '/src/base/declaring.xml', 'Magento_Catalog', null, true),
        ];
    }

    protected function tearDown(): void
    {
        @chmod($this->tmp . '/generated', 0777);
        $this->store()->clear();
        @unlink($this->tmp . '/src/frontend/default.xml');
        @unlink($this->tmp . '/src/base/declaring.xml');
        @unlink($this->tmp . '/src/frontend/foo_email_bar.xml');
        @rmdir($this->tmp . '/src/frontend');
        @rmdir($this->tmp . '/src/base');
        @rmdir($this->tmp . '/src');
        @rmdir($this->tmp);
    }

    public function testNonQualifyingThemeGetsOriginalFilesByteForByte(): void
    {
        $result = $this->stripper()->getFiles($this->theme('Magento/luma'), '*.xml');

        self::assertSame($this->files, $result);
        self::assertSame(self::DEFAULT_XML, file_get_contents($result[0]->getFilename()));
        self::assertDirectoryDoesNotExist($this->tmp . '/generated');
    }

    public function testAdminhtmlPassesThrough(): void
    {
        $result = $this->stripper()->getFiles($this->theme('Nebula/Storefront', 'adminhtml'), '*.xml');

        self::assertSame($this->files, $result);
    }

    public function testQualifyingThemeGetsStrippedCopiesWithSameIdentity(): void
    {
        $result = $this->stripper()->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        self::assertCount(2, $result);
        foreach ($result as $i => $file) {
            self::assertNotSame($this->files[$i]->getFilename(), $file->getFilename());
            self::assertSame($this->files[$i]->getFileIdentifier(), $file->getFileIdentifier());
            self::assertStringStartsWith($this->tmp . '/generated/Nebula_Storefront/', $file->getFilename());
        }
        $stripped = (string) file_get_contents($result[0]->getFilename());
        self::assertStringNotContainsString('<block', $stripped);
        self::assertStringNotContainsString('<css', $stripped);
        self::assertStringContainsString('<title>T</title>', $stripped);
        self::assertStringContainsString('<move element="footer" destination="header"/>', $stripped);
        self::assertStringNotContainsString('destination="minicart"', $stripped);
    }

    public function testChildThemeQualifiesThroughParent(): void
    {
        $theme = $this->theme('Shop/Child', 'frontend', $this->theme('Nebula/Storefront'));

        $result = $this->stripper()->getFiles($theme, '*.xml');

        self::assertStringStartsWith($this->tmp . '/generated/Shop_Child/', $result[0]->getFilename());
    }

    public function testExcludedFilePassesThrough(): void
    {
        $rules = new StripRules(['Magento_Theme' => ['default.xml' => true]]);

        $result = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        self::assertSame($this->files[0], $result[0]);
        self::assertNotSame($this->files[1], $result[1]);
    }

    public function testEmailFileOfUndeclaredModulePassesThroughByPattern(): void
    {
        file_put_contents($this->tmp . '/src/frontend/foo_email_bar.xml', self::DEFAULT_XML);
        $this->files = [new File($this->tmp . '/src/frontend/foo_email_bar.xml', 'Vendor_Module')];
        $theme = $this->theme('Nebula/Storefront');

        $stripped = $this->stripper()->getFiles($theme, '*.xml');
        $result = $this->stripper(new StripRules([], [], [], ['*_email_*.xml' => true]))->getFiles($theme, '*.xml');

        self::assertNotSame($this->files[0], $stripped[0]);
        self::assertSame($this->files[0], $result[0]);
    }

    public function testPassModeLeavesTheModuleUntouched(): void
    {
        $rules = new StripRules(moduleModes: ['Magento_Theme' => 'pass']);

        $result = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        self::assertSame($this->files[0], $result[0]);
        self::assertNotSame($this->files[1], $result[1]);
    }

    public function testAssetsOnlyModeKeepsBlocksAndDropsHeadAssets(): void
    {
        $rules = new StripRules(moduleModes: ['Magento_Theme' => 'assetsOnly']);

        $result = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        $output = (string) file_get_contents($result[0]->getFilename());
        self::assertNotSame($this->files[0]->getFilename(), $result[0]->getFilename());
        self::assertStringNotContainsString('<css', $output);
        self::assertStringContainsString('<title>T</title>', $output);
        self::assertStringContainsString('name="logo"', $output);
        self::assertStringContainsString('destination="minicart"', $output);
    }

    public function testThemeRuleKeepsABlockOnlyForThatTheme(): void
    {
        $rules = new StripRules(themeRules: [
            'Shop/Skin' => ['keptBlocks' => ['Magento_Theme' => ['default.xml' => ['logo' => true]]]],
        ]);
        $skin = $this->theme('Shop/Skin', 'frontend', $this->theme('Nebula/Storefront'));

        $plain = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');
        $kept = $this->stripper($rules)->getFiles($skin, '*.xml');

        self::assertStringNotContainsString('name="logo"', (string) file_get_contents($plain[0]->getFilename()));
        self::assertStringContainsString('name="logo"', (string) file_get_contents($kept[0]->getFilename()));
    }

    public function testChildThemeOverridesAParentRuleAndGetsItsOwnHash(): void
    {
        $rules = new StripRules(themeRules: [
            'Shop/Parent' => ['keptBlocks' => ['Magento_Theme' => ['default.xml' => ['logo' => true]]]],
            'Shop/Child' => ['keptBlocks' => ['Magento_Theme' => ['default.xml' => ['logo' => false]]]],
        ]);
        $nft = $this->theme('Nebula/Storefront');
        $parent = $this->theme('Shop/Parent', 'frontend', $nft);
        $child = $this->theme('Shop/Child', 'frontend', $parent);

        $fromParent = $this->stripper($rules)->getFiles($parent, '*.xml');
        $fromChild = $this->stripper($rules)->getFiles($child, '*.xml');

        self::assertStringContainsString('name="logo"', (string) file_get_contents($fromParent[0]->getFilename()));
        self::assertStringNotContainsString('name="logo"', (string) file_get_contents($fromChild[0]->getFilename()));
    }

    public function testGeneratedHashIncludesTheThemeCode(): void
    {
        $nft = $this->theme('Nebula/Storefront');
        $one = $this->stripper()->getFiles($this->theme('Shop/One', 'frontend', $nft), '*.xml');
        $two = $this->stripper()->getFiles($this->theme('Shop/Two', 'frontend', $nft), '*.xml');

        self::assertNotSame(basename(dirname($one[0]->getFilename())), basename(dirname($two[0]->getFilename())));
    }

    public function testKeptBlockSurvives(): void
    {
        $rules = new StripRules([], ['Magento_Theme' => ['default.xml' => ['logo' => true]]]);

        $result = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        self::assertStringContainsString('name="logo"', (string) file_get_contents($result[0]->getFilename()));
    }

    public function testBlockKeptAnywhereSurvivesInEveryModule(): void
    {
        $rules = new StripRules(keptBlocksAnywhere: ['logo' => true, 'minicart' => true]);

        $result = $this->stripper($rules)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        $default = (string) file_get_contents($result[0]->getFilename());
        self::assertStringContainsString('name="logo"', $default);
        self::assertStringContainsString('destination="minicart"', $default);
        self::assertStringContainsString('name="minicart"', (string) file_get_contents($result[1]->getFilename()));
    }

    public function testShellAttributesFollowTheFileRule(): void
    {
        file_put_contents(
            $this->tmp . '/src/frontend/default.xml',
            '<?xml version="1.0"?><page><body><referenceBlock name="logo" template="Vendor_Module::logo.phtml"/></body></page>'
        );
        $opted = new StripRules(keptShellAttributes: ['Magento_Theme' => ['default.xml' => ['logo' => true]]]);

        $default = $this->stripper()->getFiles($this->theme('Nebula/Storefront'), '*.xml');
        $optedIn = $this->stripper($opted)->getFiles($this->theme('Nebula/Storefront'), '*.xml');

        self::assertStringNotContainsString('referenceBlock', (string) file_get_contents($default[0]->getFilename()));
        self::assertStringContainsString(
            '<referenceBlock name="logo" template="Vendor_Module::logo.phtml"/>',
            (string) file_get_contents($optedIn[0]->getFilename())
        );
    }

    public function testExistingGeneratedFileIsNotRewritten(): void
    {
        $theme = $this->theme('Nebula/Storefront');
        $first = $this->stripper()->getFiles($theme, '*.xml')[0]->getFilename();
        file_put_contents($first, 'marker');

        $second = $this->stripper()->getFiles($theme, '*.xml')[0]->getFilename();

        self::assertSame($first, $second);
        self::assertSame('marker', file_get_contents($second));
    }

    public function testEditedSourceRegenerates(): void
    {
        $theme = $this->theme('Nebula/Storefront');
        $first = $this->stripper()->getFiles($theme, '*.xml')[0]->getFilename();
        file_put_contents(
            $this->tmp . '/src/frontend/default.xml',
            str_replace('<title>T</title>', '<title>Edited</title>', self::DEFAULT_XML)
        );

        $second = $this->stripper()->getFiles($theme, '*.xml')[0]->getFilename();

        self::assertNotSame($first, $second);
        self::assertSame(basename($first), basename($second));
        self::assertStringContainsString('<title>Edited</title>', (string) file_get_contents($second));
    }

    public function testReadOnlyStoreServesSourceAndLogsCriticalOncePerFile(): void
    {
        mkdir($this->tmp . '/generated', 0555);
        $logger = $this->createMock(LoggerInterface::class);
        $logged = [];
        $logger->expects(self::exactly(2))->method('critical')
            ->willReturnCallback(static function (string $message) use (&$logged): void {
                $logged[] = $message;
            });
        $stripper = $this->stripper(null, $logger);
        $theme = $this->theme('Nebula/Storefront');

        $first = $stripper->getFiles($theme, '*.xml');
        $second = $stripper->getFiles($theme, '*.xml');

        self::assertSame($this->files[0], $first[0]);
        self::assertSame($this->files[0], $second[0]);
        self::assertSame(self::DEFAULT_XML, file_get_contents($first[0]->getFilename()));
        self::assertStringContainsString('Nebula/Storefront/Magento_Theme/default.xml', $logged[0]);
        self::assertSame(
            ['Nebula/Storefront/Magento_Theme/default.xml', 'Nebula/Storefront/Magento_Catalog/declaring.xml'],
            array_keys($stripper->getFallbacks())
        );
    }

    /**
     * @param StripRules|null $rules
     * @param LoggerInterface|null $logger
     * @return ModuleLayoutStripper
     */
    private function stripper(?StripRules $rules = null, ?LoggerInterface $logger = null): ModuleLayoutStripper
    {
        $subject = $this->createStub(CollectorInterface::class);
        $subject->method('getFiles')->willReturn($this->files);
        $pageLayouts = $this->createStub(CollectorInterface::class);
        $pageLayouts->method('getFiles')->willReturn([]);
        $fileFactory = $this->createStub(FileFactory::class);
        $fileFactory->method('create')->willReturnCallback(
            static fn (string $filename, string $module = '', ?ThemeInterface $theme = null, bool $isBase = false): File
                => new File($filename, $module, $theme, $isBase)
        );

        return new ModuleLayoutStripper(
            $subject,
            $pageLayouts,
            new StorefrontThemeMatcher(['Nebula/Storefront' => true]),
            $rules ?? new StripRules(),
            new LayoutXmlStripper(),
            $this->store(),
            $fileFactory,
            $logger ?? new NullLogger()
        );
    }

    /**
     * @return GeneratedFileStore
     */
    private function store(): GeneratedFileStore
    {
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturn($this->tmp . '/generated');

        return new GeneratedFileStore($this->createStub(Filesystem::class), $config);
    }

    /**
     * @param string $code
     * @param string $area
     * @param ThemeInterface|null $parent
     * @return ThemeInterface
     */
    private function theme(string $code, string $area = 'frontend', ?ThemeInterface $parent = null): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn($code);
        $theme->method('getArea')->willReturn($area);
        $theme->method('getFullPath')->willReturn($area . '/' . $code);
        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }
}
