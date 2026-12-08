<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Nebula\LayoutStrip\Model\GeneratedFileStore;
use PHPUnit\Framework\TestCase;

class GeneratedFileStoreTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/layout-strip-store-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        $this->store($this->tmp . '/out')->clear();
        @rmdir($this->tmp . '/var');
        @rmdir($this->tmp);
    }

    public function testDefaultsToVarDirectory(): void
    {
        $store = $this->store(null);

        self::assertSame($this->tmp . '/var/nebula/layout-strip', $store->getBaseDir());
    }

    public function testRelativeOverrideIsIgnored(): void
    {
        self::assertSame($this->tmp . '/var/nebula/layout-strip', $this->store('relative/path')->getBaseDir());
    }

    public function testObtainWritesOnceAndReusesExistingFile(): void
    {
        $store = $this->store($this->tmp . '/out');
        $calls = 0;
        $generate = static function () use (&$calls): string {
            $calls++;
            return '<layout/>';
        };

        $path = $store->obtain('Nebula/Storefront', 'Magento_Theme', 'abc', 'default.xml', $generate);
        $again = $store->obtain('Nebula/Storefront', 'Magento_Theme', 'abc', 'default.xml', $generate);

        self::assertSame($this->tmp . '/out/Nebula_Storefront/Magento_Theme/abc/default.xml', $path);
        self::assertSame($path, $again);
        self::assertSame(1, $calls);
        self::assertSame('<layout/>', file_get_contents($path));
        self::assertSame(['default.xml'], array_values(array_diff(scandir(dirname($path)) ?: [], ['.', '..'])));
    }

    public function testClearRemovesEverything(): void
    {
        $store = $this->store($this->tmp . '/out');
        $store->obtain('Nebula/Storefront', 'Magento_Theme', 'a', 'default.xml', static fn (): string => '<layout/>');
        $store->obtain('Nebula/Storefront', 'Magento_Cms', 'b', 'cms_index_index.xml', static fn (): string => '<layout/>');

        self::assertSame(2, $store->clear());
        self::assertDirectoryDoesNotExist($this->tmp . '/out');
    }

    public function testPruneLeavesOnlyReferencedHashes(): void
    {
        $build = static fn (): string => '<layout/>';
        $old = $this->store($this->tmp . '/out');
        $old->obtain('Nebula/Storefront', 'Magento_Theme', 'old', 'default.xml', $build);
        $old->obtain('Nebula/Storefront', 'Magento_Cms', 'gone', 'cms_index_index.xml', $build);
        $old->obtain('Nebula/Child', 'Magento_Theme', 'child', 'default.xml', $build);

        $store = $this->store($this->tmp . '/out');
        $store->obtain('Nebula/Storefront', 'Magento_Theme', 'new', 'default.xml', $build);

        self::assertSame(3, $store->prune());
        self::assertSame(
            [$this->tmp . '/out/Nebula_Storefront/Magento_Theme/new/default.xml'],
            self::files($this->tmp . '/out')
        );
    }

    public function testPruneOfOneThemeLeavesOtherThemes(): void
    {
        $build = static fn (): string => '<layout/>';
        $old = $this->store($this->tmp . '/out');
        $old->obtain('Nebula/Storefront', 'Magento_Theme', 'old', 'default.xml', $build);
        $old->obtain('Nebula/Child', 'Magento_Theme', 'child', 'default.xml', $build);

        $store = $this->store($this->tmp . '/out');
        $store->obtain('Nebula/Storefront', 'Magento_Theme', 'new', 'default.xml', $build);

        self::assertSame(1, $store->prune('Nebula/Storefront'));
        self::assertSame(
            [
                $this->tmp . '/out/Nebula_Child/Magento_Theme/child/default.xml',
                $this->tmp . '/out/Nebula_Storefront/Magento_Theme/new/default.xml',
            ],
            self::files($this->tmp . '/out')
        );
    }

    /**
     * @param string $dir
     * @return list<string> Sorted absolute paths of the files below the directory
     */
    private static function files(string $dir): array
    {
        $files = [];
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            if ($item instanceof \SplFileInfo) {
                $files[] = $item->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param string|null $configured
     * @return GeneratedFileStore
     */
    private function store(?string $configured): GeneratedFileStore
    {
        $var = $this->createStub(ReadInterface::class);
        $var->method('getAbsolutePath')->willReturn($this->tmp . '/var/');
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturnMap([[DirectoryList::VAR_DIR, 'file', $var]]);
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturnMap([[GeneratedFileStore::CONFIG_PATH, null, $configured]]);

        return new GeneratedFileStore($filesystem, $config);
    }
}
