<?php

/**
 * PHPUnit bootstrap for the monorepo.
 *
 * THE HARNESS AUTOLOADER (required)
 *
 * `<repo>/vendor/autoload.php` resolves every package here through the path
 * repositories, plus mage-os/framework, so a test can type-hint against either.
 * Without it there is nothing to test against and the run aborts.
 *
 * THE NEBULA CLASSES (optional, and deliberately NOT the host autoloader)
 *
 * The cross-stack seam test needs the `Nebula\*` classes (Image, CategoryHero, Checkout) nft-core feature-detects.
 * Those live in the Nebula admin package, which is a sibling in the host Magento
 * install and is not — and must never become — a Composer dependency of anything
 * here. The obvious way to reach them is to `require` the host install's
 * `vendor/autoload.php` as a second loader. **That does not work, and the reason is
 * worth writing down because it will be rediscovered otherwise:**
 *
 *     LogicException: Library 'magento/framework' from '<host>/vendor/magento/framework'
 *     has been already defined in '<repo>/vendor/mage-os/framework'.
 *
 * Composer's `autoload_real` executes every registered `files` entry, and Magento's
 * `registration.php` files call `ComponentRegistrar::register()`, which throws on a
 * duplicate name. The harness already has mage-os/framework registered under the
 * name `magento/framework`; the host has the real one. Two Magento trees cannot be
 * autoloaded into one process, ever.
 *
 * So this reads the host's PSR-4 map — `vendor/composer/autoload_psr4.php` is a
 * plain `return [...]`, no side effects — and registers a loader for the `Nebula\`
 * prefixes only. Nothing Magento is registered, nothing executes, and the seam test
 * gets exactly the classes it reflects over. Anything those classes need at
 * declaration time (Magento interfaces, mostly) resolves through the harness loader,
 * which is registered first and stays authoritative.
 *
 * When there is no host install the map is absent, the prefixes are not registered,
 * and the seam test skips — which is the correct answer for a standalone clone,
 * where the `class_exists()` false branch is the supported configuration.
 */

declare(strict_types=1);

$harness = __DIR__ . '/../vendor/autoload.php';

if (!is_file($harness)) {
    fwrite(STDERR, "phpunit-bootstrap: no vendor/autoload.php — run `composer install` at the repo root.\n");
    exit(1);
}

require $harness;

/**
 * The category form plugins and their tests name one Nebula admin interface. A
 * standalone clone has no admin, so a stub stands in for it. Registered last, so
 * a real host install always wins.
 */
$stubResolver = static function (): void {
    spl_autoload_register(static function (string $class): void {
        if ($class === 'Nebula\\Component\\Api\\V1\\DefinitionResolverInterface') {
            require_once __DIR__ . '/stubs/DefinitionResolverInterface.php';
        } elseif ($class === 'Magento\\Catalog\\Model\\ResourceModel\\Category\\CollectionFactory') {
            require_once __DIR__ . '/stubs/CategoryCollectionFactory.php';
        } elseif ($class === 'Nebula\\StorefrontCore\\ViewModel\\ThemeConfigFactory') {
            require_once __DIR__ . '/stubs/ThemeConfigFactory.php';
        }
    }, true, false);
};

/**
 * NEBULA_HOST_ROOT names the host explicitly, for a host the walk below cannot
 * reach (a clone outside the install, or a Pro checkout not yet installed).
 * Otherwise walk up looking for a directory that is actually a Magento root, rather than
 * counting levels: the depth depends on where the repo was cloned, and a wrong
 * count fails silently as "no map found" — which reads exactly like "no host
 * install", the case that is meant to skip.
 */
$hostRoot = null;
$dir = __DIR__;
$override = getenv('NEBULA_HOST_ROOT');
if (is_string($override) && is_file($override . '/vendor/composer/autoload_psr4.php')) {
    $hostRoot = rtrim($override, '/');
}
for ($i = 0; $hostRoot === null && $i < 8; $i++) {
    $dir = dirname($dir);
    if ($dir === '/' || $dir === '') {
        break;
    }
    if (is_file($dir . '/app/etc/env.php') && is_file($dir . '/vendor/composer/autoload_psr4.php')) {
        $hostRoot = $dir;
        break;
    }
}

if ($hostRoot === null) {
    $stubResolver();

    return;
}

/** @var array<string, list<string>> $map */
$map = require $hostRoot . '/vendor/composer/autoload_psr4.php';

$nebula = [];
foreach ($map as $prefix => $paths) {
    if (str_starts_with($prefix, 'Nebula\\')) {
        $nebula[$prefix] = $paths;
    }
}

if ($nebula === []) {
    $stubResolver();

    return;
}

// Appended, not prepended: the harness must win for anything both can resolve.
spl_autoload_register(static function (string $class) use ($nebula): void {
    foreach ($nebula as $prefix => $paths) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        foreach ($paths as $path) {
            $file = rtrim($path, '/') . '/' . $relative;
            if (is_file($file)) {
                require_once $file;

                return;
            }
        }
    }
}, true, false);

$stubResolver();
