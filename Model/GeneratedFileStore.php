<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Where stripped layout files live on disk.
 *
 * Files are content addressed, so an existing file is always current and is never rewritten. That keeps a
 * cold layout cache from touching disk and lets an edited source file land beside the old one.
 */
class GeneratedFileStore
{
    public const CONFIG_PATH = 'nebula/layout_strip/path';
    private const DEFAULT_SUBDIR = 'nebula/layout-strip';

    /** @var array<string, true> Hash directories handed out by this instance, keyed by absolute path */
    private array $referenced = [];

    /**
     * @param Filesystem $filesystem
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * Root directory of the generated files: `env.php` override when absolute, else under `var/`.
     *
     * @return string
     */
    public function getBaseDir(): string
    {
        $configured = $this->deploymentConfig->get(self::CONFIG_PATH);
        if (is_string($configured) && str_starts_with($configured, '/')) {
            return rtrim($configured, '/');
        }

        return rtrim($this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR)->getAbsolutePath(), '/')
            . '/' . self::DEFAULT_SUBDIR;
    }

    /**
     * Path of a generated file, creating it with the generator when it does not exist yet.
     *
     * @param string $themeCode
     * @param string $module
     * @param string $hash Content hash of source plus rules
     * @param string $basename File name, kept identical to the source so layout overrides still match
     * @param callable(): string $generate Produces the file content
     * @return string Absolute path
     * @throws FileSystemException
     */
    public function obtain(string $themeCode, string $module, string $hash, string $basename, callable $generate): string
    {
        $dir = implode('/', [
            $this->getBaseDir(),
            self::segment($themeCode),
            self::segment($module),
            self::segment($hash),
        ]);
        $path = $dir . '/' . self::segment($basename);
        $this->referenced[$dir] = true;
        if (is_file($path)) {
            return $path;
        }

        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new FileSystemException(__('Cannot create directory %1', $dir));
        }
        $temp = $dir . '/.' . self::segment($basename) . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($temp, $generate()) === false) {
            throw new FileSystemException(__('Cannot write %1', $temp));
        }
        // Rename is atomic on one filesystem, so a concurrent request never reads a half-written file.
        if (!@rename($temp, $path)) {
            @unlink($temp);
            if (!is_file($path)) {
                throw new FileSystemException(__('Cannot write %1', $path));
            }
        }

        return $path;
    }

    /**
     * Remove hash directories this instance did not hand out, so only the output of the last build remains.
     *
     * @param string|null $themeCode Limit pruning to one theme; null prunes every theme
     * @return int Number of hash directories removed
     */
    public function prune(?string $themeCode = null): int
    {
        $base = $this->getBaseDir();
        $themeDirs = $themeCode === null
            ? self::subdirs($base)
            : array_filter([$base . '/' . self::segment($themeCode)], 'is_dir');
        $removed = 0;
        foreach ($themeDirs as $themeDir) {
            foreach (self::subdirs($themeDir) as $moduleDir) {
                foreach (self::subdirs($moduleDir) as $hashDir) {
                    if (!isset($this->referenced[$hashDir]) && self::removeTree($hashDir)) {
                        $removed++;
                    }
                }
                @rmdir($moduleDir);
            }
            @rmdir($themeDir);
        }

        return $removed;
    }

    /**
     * Remove every generated file.
     *
     * @return int Number of files removed
     */
    public function clear(): int
    {
        $base = $this->getBaseDir();
        if (!is_dir($base)) {
            return 0;
        }
        $removed = 0;
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
                continue;
            }
            if (@unlink($item->getPathname())) {
                $removed++;
            }
        }
        @rmdir($base);

        return $removed;
    }

    /**
     * @param string $dir
     * @return list<string> Absolute paths of the real subdirectories
     */
    private static function subdirs(string $dir): array
    {
        $entries = is_dir($dir) ? (scandir($dir) ?: []) : [];
        $dirs = [];
        foreach ($entries as $entry) {
            $path = $dir . '/' . $entry;
            if ($entry !== '.' && $entry !== '..' && is_dir($path) && !is_link($path)) {
                $dirs[] = $path;
            }
        }

        return $dirs;
    }

    /**
     * @param string $dir
     * @return bool Whether the directory is gone
     */
    private static function removeTree(string $dir): bool
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
                continue;
            }
            @unlink($item->getPathname());
        }

        return @rmdir($dir);
    }

    /**
     * Make a value safe as one path segment; theme codes contain a slash.
     *
     * @param string $value
     * @return string
     */
    private static function segment(string $value): string
    {
        $safe = preg_replace('~[^A-Za-z0-9_.-]~', '_', $value) ?? '';

        return trim($safe, '.') === '' ? '_' : $safe;
    }
}
