<?php

declare(strict_types=1);

/**
 * Nebula Storefront — run the CMS component vocabulary audit without a Magento install (dev and CI).
 *
 * Runs `bin/magento nebula:storefront:cms:vocabulary` (storefront-pro's own VocabularyAudit and command) through this
 * repo's harness autoloader. The command and the component templates ship in Nebula-Suite/nebula-pro, so the
 * audit needs a checkout of it. Every module under src/ counts, module-nebula-seo's component templates
 * included. Further checkouts that register modules are passed after it, so the audit sees the template
 * roots a shop does:
 *
 *   php dev/check-vocabulary.php <path-to-nebula-pro-checkout> [<extra-module-checkout>...]
 *
 * Modules are discovered from the registration.php files of every checkout and every one of them
 * counts as enabled, which is what a shop carrying them serves. The skins are the
 * built bundles in the theme's web/dist, so build the theme first.
 *
 * Exit codes are the command's: 0 clean, 1 findings, 2 the audit could not run.
 */

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Nebula\StorefrontCore\Model\ModuleAsset\Registry;
use Nebula\StorefrontCore\Model\Tailwind\TemplateClassScanner;
use Nebula\StorefrontPro\Console\Command\CheckNebulaVocabulary;
use Nebula\StorefrontPro\Model\Cms\VocabularyAudit;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

$root = dirname(__DIR__);
$pro = $argv[1] ?? '';
// Nebula-Suite/nebula-pro keeps its packages under packages/, the consolidated Nebula-Suite/pro under src/.
$proPackages = is_dir($pro . '/src') ? $pro . '/src' : $pro . '/packages';
if ($pro === '' || !is_dir($proPackages)) {
    fwrite(STDERR, "Usage: php dev/check-vocabulary.php <path-to-nebula-pro-checkout> [<extra-module-checkout>...]\n");
    exit(2);
}
require $root . '/vendor/autoload.php';

// Same worktree vendor trap as regen-safelist.php: load the audited code from these checkouts.
$packages = [
    'Nebula\\StorefrontCore\\' => $root . '/src/magento2-storefront-core',
    'Nebula\\StorefrontPro\\' => $proPackages . '/magento2-storefront-pro',
];
spl_autoload_register(static function (string $class) use ($packages): void {
    foreach ($packages as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }
}, true, true);
$expected = [
    VocabularyAudit::class => $pro,
    CheckNebulaVocabulary::class => $pro,
    TemplateClassScanner::class => $root,
    Registry::class => $root,
];
foreach ($expected as $class => $checkout) {
    $file = (string) realpath((string) (new ReflectionClass($class))->getFileName());
    if (!str_starts_with($file, (string) realpath($checkout) . '/')) {
        fwrite(STDERR, "Refusing: {$class} loaded from {$file}, outside {$checkout}.\n");
        exit(2);
    }
}

/**
 * Module name => directory, read from every registration.php under the given package roots.
 *
 * @param string[] $packageRoots
 * @return array<string, string>
 */
function registeredModules(array $packageRoots): array
{
    $modules = [];
    foreach ($packageRoots as $packageRoot) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->getFilename() !== 'registration.php' || str_contains($path, '/node_modules/')) {
                continue;
            }
            if (preg_match("/ComponentRegistrar::MODULE,\\s*'([^']+)',\\s*__DIR__\\s*\\)/", (string) file_get_contents($path), $m)) {
                $modules[$m[1]] = dirname($path);
            }
        }
    }
    ksort($modules);
    return $modules;
}

$extra = array_slice($argv, 2);
foreach ($extra as $checkout) {
    if (!is_dir($checkout)) {
        fwrite(STDERR, "Not a directory: {$checkout}\n");
        exit(2);
    }
}
$modules = registeredModules([$root . '/src', $proPackages, ...$extra]);
$theme = $root . '/src/magento2-theme-storefront';

$registrar = new class ($modules, $theme) extends ComponentRegistrar {
    /** @param array<string, string> $modules */
    public function __construct(private readonly array $modules, private readonly string $theme)
    {
    }

    public function getPaths($type)
    {
        return $type === self::MODULE ? $this->modules : [];
    }

    public function getPath($type, $componentName)
    {
        return match ($type) {
            self::MODULE => $this->modules[$componentName] ?? null,
            self::THEME => $componentName === 'frontend/Nebula/Storefront' ? $this->theme : null,
            default => null,
        };
    }
};

$assetIds = [];
foreach ($modules as $name => $dir) {
    if (is_file($dir . '/view/frontend/web/css/module.css')) {
        $assetIds[] = $name . '::css/module.css';
    }
}
$moduleAssets = new class ($assetIds) extends Registry {
    /** @param string[] $ids */
    public function __construct(private readonly array $ids)
    {
    }

    public function assetIds(): array
    {
        return $this->ids;
    }
};

$file = new File();
$command = new CheckNebulaVocabulary(
    new VocabularyAudit($registrar, $file, new TemplateClassScanner($file), $moduleAssets)
);
exit($command->run(new ArrayInput(['--show-roots' => true]), new ConsoleOutput()));
