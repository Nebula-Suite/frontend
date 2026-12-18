<?php

declare(strict_types=1);

/**
 * Shared bootstrap for the static-analysis and unit-test gates.
 *
 * The defects below made both gates unrunnable, or silently wrong, in a normal
 * development checkout, and all are fixed here rather than in each tool's config.
 *
 * 1. **Finding the Magento autoloader.** `phpstan.neon.dist` and
 *    `phpunit.xml.dist` both pointed at `../vendor/autoload.php`, which assumes
 *    the package is a direct child of the Magento root. It is not when the
 *    package is developed as a Composer *path* repository: it then lives at
 *    something like `<root>/package-source/<vendor>/m2-nebula`, the relative
 *    path resolves to a directory with no `vendor/` in it, and the tool exits
 *    at bootstrap before reading a single file. That is why the gates carried
 *    stale numbers for months, and why the suite looked red for reasons that
 *    had nothing to do with the tests. Walk up looking for a directory that
 *    *is* a Magento root instead of counting levels.
 *
 *    `dev-tools/vendor/autoload.php` exists too and is not the one wanted,
 *    hence the `app/etc` test: this package's own tooling has no Magento
 *    application beside it.
 *
 * 2. **Modules newer than the last `composer dump-autoload`.** The install's
 *    autoloader only knows the modules that existed when it was last dumped, so
 *    a branch adding a module raised hundreds of `Class ... not found` errors
 *    that were pure artifacts. Registering every `code/Qoliber/*` namespace
 *    here makes a checkout self-describing: what is on disk is what loads.
 *
 * Same defect and same fix as the PHPUnit fixture paths, see
 * `NebulaUiTransformer\Test\Unit\VendorModulePath`.
 *
 * 3. **Saying what it did.** The bootstrap serves two distinct roots: the
 *    CHECKOUT whose modules it registers, and the INSTALL whose autoloader it
 *    loads. When registration silently matched nothing, every class fell
 *    through to the install's vendor tree, and a green suite from a worktree
 *    had tested whatever branch the shared checkout was holding
 *    (nebula-dev-tools#6, demonstrated twice: a false verification on
 *    nebula-pro#35, and 256 plausible "class does not exist" errors during a
 *    rename window). So the bootstrap states, on every run, how many namespaces
 *    it registered and from where, and where unregistered classes will resolve,
 *    and it refuses to continue when it registered nothing: zero can never mask
 *    a real result, and a run that continued would measure a tree nobody chose.
 *    A suite run from outside the checkout (a worktree, with the install as the
 *    working directory) names the checkout explicitly with NEBULA_CHECKOUT_ROOT.
 *    A run with no install above it (a bare CI checkout) names the install with
 *    NEBULA_MAGENTO_ROOT, which each runner declares in its own .env because the
 *    runner machines do not share a home directory, and a wrong path refuses
 *    rather than falling through to the walk. Every run also
 *    states which host and PHP answered, because two runner machines share one
 *    label and drift between them must be visible in ordinary output.
 */

require __DIR__ . '/bootstrap-functions.php';

// The CHECKOUT root: whose modules to register. Until 2026-08-13 this file lived at
// <consumer>/dev-tools/bootstrap.php and `dirname(__DIR__)` was the consumer; now it ships in
// nebula/dev-tools and sits in a vendor directory whose depth the consumer decides. Every
// tool that loads it (phpstan, phpunit) is invoked from the consumer root, so that is the default;
// NEBULA_CHECKOUT_ROOT overrides it when the checkout is not the working directory
// (phpunit -c <worktree>/phpunit.xml.dist run from the install root).
$checkoutRoot = getcwd() !== false ? getcwd() : dirname(__DIR__);
$declaredRoot = getenv('NEBULA_CHECKOUT_ROOT');

if (is_string($declaredRoot) && $declaredRoot !== '') {
    $resolvedRoot = realpath($declaredRoot);

    if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
        fwrite(
            STDERR,
            'Nebula bootstrap: NEBULA_CHECKOUT_ROOT is set to ' . $declaredRoot
            . ", which is not a directory.\n"
        );

        exit(1);
    }

    $checkoutRoot = $resolvedRoot;
}

// The INSTALL root: whose autoloader to load. NEBULA_MAGENTO_ROOT names it
// outright: a CI checkout is $GITHUB_WORKSPACE with no install above it, so there
// is nothing for the walk to find, and the runner's bare install lives elsewhere.
// Each runner declares its own path in <runner>/.env; a workflow cannot, because
// the runner machines do not share a home directory. Checked BEFORE the walk, and set-but-wrong
// is a refusal rather than a fall-through: the walk would find a different install
// or none, and either way the run measures a root nobody chose. That is the same
// discipline as NEBULA_CHECKOUT_ROOT above, and CI hits the wrong-path case first.
$loaded = false;
$installRoot = null;
$declaredInstall = getenv('NEBULA_MAGENTO_ROOT');
$walkStarts = array_unique(array_filter([$checkoutRoot, getcwd() ?: null]));

if (is_string($declaredInstall) && $declaredInstall !== '') {
    $resolvedInstall = realpath($declaredInstall);

    if ($resolvedInstall === false
        || !is_file($resolvedInstall . '/vendor/autoload.php')
        || !is_dir($resolvedInstall . '/app/etc')
    ) {
        fwrite(
            STDERR,
            'Nebula bootstrap: NEBULA_MAGENTO_ROOT is set to ' . $declaredInstall
            . ", which is not a Magento root.\n"
            . "A Magento root carries vendor/autoload.php and app/etc. Fix the path;\n"
            . "the walk-up is not tried when the variable is set, because a run that\n"
            . "quietly resolved a different install would measure a root nobody chose.\n"
        );

        exit(1);
    }

    require $resolvedInstall . '/vendor/autoload.php';

    if (!defined('BP')) {
        define('BP', $resolvedInstall);
    }

    $loaded = true;
    $installRoot = $resolvedInstall;
    $walkStarts = [];
}

foreach ($walkStarts as $start) {
    $directory = $start;

    while ($directory !== dirname($directory)) {
        $autoload = $directory . '/vendor/autoload.php';

        if (is_file($autoload) && is_dir($directory . '/app/etc')) {
            require $autoload;

            // Tests that read core's own XML as a fixture locate `vendor/` from `BP`
            // when it is defined, and otherwise from wherever `ClassLoader.php` was
            // loaded. Under `dev-tools/vendor/bin/phpunit` that is dev-tools' own
            // autoloader, so they looked for `magento/module-cms` beside the linter
            // and skipped themselves. Stating the root removes the guess.
            if (!defined('BP')) {
                define('BP', $directory);
            }

            $loaded = true;
            $installRoot = $directory;
            break 2;
        }

        $directory = dirname($directory);
    }
}

if (!$loaded || $installRoot === null) {
    $message = 'Nebula bootstrap: no Magento install found above ' . implode(' or ', $walkStarts) . ".\n"
        . "The gates need the install's autoloader to resolve Magento classes.\n";

    // Which of the two ways this line was reached. A set-but-wrong path refuses
    // above, naming itself, so arriving here means the variable was never set and
    // the walk was the only candidate. Saying so keeps the reader out of this file:
    // in a normal checkout the path above is wrong, while a CI checkout has nothing
    // above it by construction and the message should not read like a bad path.
    if (!is_string($declaredInstall) || $declaredInstall === '') {
        $message .= "NEBULA_MAGENTO_ROOT is not set, so that walk was the only candidate.\n";

        if (getenv('GITHUB_ACTIONS') === 'true') {
            $message .= "A CI checkout never has an install above it. Declare the install in this\n"
                . "runner's own .env as NEBULA_MAGENTO_ROOT=<path>, rather than in the workflow:\n"
                . "the runner machines do not share a home directory, so no single literal path\n"
                . "names every machine's install.\n";
        }
    }

    fwrite(STDERR, $message);

    exit(1);
}

fwrite(STDERR, 'Nebula bootstrap: Magento autoloader from ' . $installRoot . "/vendor/autoload.php\n");

// Two runner machines share one label, so which host answered a job is part of a
// result's provenance: if the installs, PHP or Node drift, a job passes or fails
// depending on which machine picked it up, and this line is where that shows.
fwrite(
    STDERR,
    'Nebula bootstrap: on ' . (gethostname() ?: 'unknown host') . ', php ' . PHP_VERSION
    . ', Magento root ' . $installRoot . "\n"
);

$moduleDirs = nebula_bootstrap_module_dirs($checkoutRoot);

// Zero is refusal, not information. Continuing would run the suite against the
// install's classes, which under path repositories are the shared checkout on
// whatever branch it happens to hold; a green result then says nothing about
// this checkout, and a red one lists somebody else's failures.
if ($moduleDirs === []) {
    fwrite(
        STDERR,
        'Nebula bootstrap: registered 0 module namespaces from ' . $checkoutRoot . ".\n"
        . "Looked for code/<Vendor>/<Module> and packages/<package>/code/<Vendor>/<Module>.\n"
        . 'A run that continued would test the classes ' . $installRoot . "/vendor resolves,\n"
        . "not this checkout's (nebula-dev-tools#6). If the checkout under test is elsewhere,\n"
        . "name it with NEBULA_CHECKOUT_ROOT.\n"
    );

    exit(1);
}

// Point every module namespace at this checkout, ahead of whatever the install
// resolved them to. Under a path repository these are the same files; under a
// released install they are not, and the checkout is the one being tested.
//
// `*/*` rather than `Qoliber/*`: every Nebula package uses <Vendor>/<Module> as of 2026-08-06,
// and two of the admin's own modules are under code/Siteation. Hardcoding one vendor was already
// wrong here before this file was shared — Siteation_NebulaPasskey and the theme switcher were
// simply not registered, and the symptom of that is a "class not found" in a test for code that
// is plainly on disk.
$loader = new \Composer\Autoload\ClassLoader();

foreach ($moduleDirs as $modulePath) {
    $module = basename($modulePath);
    $vendor = basename(dirname($modulePath));
    $loader->addPsr4($vendor . '\\' . $module . '\\', $modulePath);
}

$loader->register(true);

fwrite(
    STDERR,
    'Nebula bootstrap: registered ' . count($moduleDirs) . ' module namespace(s) from '
    . $checkoutRoot . "\n"
);

// Classes outside the checkout still resolve through the install, and under path
// repositories those are working trees on their own branches. Name them, with
// their HEAD, so any suite output carries the provenance of the classes it ran
// against and "is this my failure" stops being a research question.
//
// This line exists because a tree silently on the wrong branch is invisible and
// expensive: a suite runs, passes, and has measured code nobody asked about. On
// its first live run this line found exactly that, a shared checkout sitting on
// a feature branch in a repository nobody was working in, and it was the first
// time anything told us rather than someone noticing (the second such drift in
// one week).
$fallthrough = nebula_bootstrap_fallthrough_targets($installRoot);

if ($fallthrough !== []) {
    $lines = [];

    foreach ($fallthrough as $target => $head) {
        $lines[] = $target . ($head !== null ? ' (HEAD ' . $head . ')' : '');
    }

    fwrite(
        STDERR,
        'Nebula bootstrap: unregistered qoliber classes resolve via ' . $installRoot
        . '/vendor to ' . implode(', ', $lines) . "\n"
    );
}

// 4. **Classes Magento generates rather than ships.** `SomethingFactory`,
//    `SomethingProxy` and the extension-attribute classes have no source file;
//    DI writes them into `generated/code` on first use. A unit test never runs
//    DI, so a constructor type-hinted on a factory cannot be stubbed at all —
//    PHPUnit refuses to double a class that does not exist, and the test fails
//    for a reason that has nothing to do with the code under test. Magento
//    ships an autoloader that generates them in memory; registering it makes
//    factory-injected collaborators testable the same way any other one is.
//    The generated sources are written under the system temp dir, not into the
//    checkout: they are a build artifact of running the gates and nothing
//    should be tempted to commit them.
if (class_exists(\Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader::class)) {
    spl_autoload_register(
        [
            new \Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader(
                [
                    new \Magento\Framework\TestFramework\Unit\Autoloader\ExtensionAttributesGenerator(),
                    new \Magento\Framework\TestFramework\Unit\Autoloader\FactoryGenerator(),
                    new \Magento\Framework\TestFramework\Unit\Autoloader\ProxyGenerator(),
                ],
                new \Magento\Framework\Code\Generator\Io(
                    new \Magento\Framework\Filesystem\Driver\File(),
                    sys_get_temp_dir() . '/nebula-generated'
                )
            ),
            'load',
        ]
    );
}
