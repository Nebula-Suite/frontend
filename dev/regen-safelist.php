<?php

declare(strict_types=1);

/**
 * Nebula Storefront — regenerate the template-class safelist without a Magento install (dev only).
 *
 * Runs nft-core's own SourceGenerator, scanned-only, the same code `bin/magento nebula:storefront:build
 * --scanned-only` runs, through this repo's harness autoloader, with the theme resolved to this
 * checkout. It writes src/magento2-theme-storefront/web/css/generated/tailwind-scanned.txt
 * and nothing else: layout XML generated from nft-layout JSON still needs the real command.
 *
 *   php dev/regen-safelist.php
 *
 * It matches the installed command only while no companion modules are configured for the scan
 * (`inputs-scope: theme-only`), which is what the shops here and CI see.
 */

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Filesystem\Driver\File;
use Nebula\StorefrontCore\Model\Tailwind\SourceGenerator;
use Nebula\StorefrontCore\Model\Tailwind\TemplateClassScanner;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// A worktree's vendor/ is often a symlink into the shared checkout, and its path links would then
// load that checkout's generator (the worktree vendor trap). Load nft-core from this repo first,
// and refuse if the generator still comes from anywhere else.
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Nebula\\StorefrontCore\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/src/magento2-storefront-core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
}, true, true);
foreach ([SourceGenerator::class, TemplateClassScanner::class] as $class) {
    $file = (string) realpath((string) (new ReflectionClass($class))->getFileName());
    if (!str_starts_with($file, (string) realpath($root) . '/')) {
        fwrite(STDERR, "Refusing: {$class} loaded from {$file}, outside this checkout ({$root}).\n");
        exit(1);
    }
}

$theme = $root . '/src/magento2-theme-storefront';
$registrar = new class ($theme) extends ComponentRegistrar {
    public function __construct(private readonly string $theme)
    {
    }

    public function getPath($type, $componentName)
    {
        return $type === self::THEME && $componentName === 'frontend/Nebula/Storefront' ? $this->theme : null;
    }
};
// Scanned-only never writes the manifest, but the generator still resolves its directory.
$directoryList = new class extends DirectoryList {
    public function __construct()
    {
    }

    public function getPath($code)
    {
        return sys_get_temp_dir();
    }
};
$events = new class implements ManagerInterface {
    public function dispatch($eventName, array $data = [])
    {
    }
};

$file = new File();
$generator = new SourceGenerator($registrar, $events, $file, $directoryList, new TemplateClassScanner($file));
$result = $generator->generate(true);

foreach ($result['scanned'] as $code => $count) {
    echo "scanned {$code} → {$count} template class token(s)\n";
}
