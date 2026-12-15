<?php

declare(strict_types=1);

/**
 * Nebula Storefront: lint the layout strip rules without a Magento install (dev and CI).
 *
 * Runs the checks of `bin/magento nebula:layout-strip:lint` over the packages of this repo and the
 * Magento modules the harness installs, all counted as enabled, and the frontend themes of this repo
 * with their lineage read from theme.xml.
 *
 *   php dev/check-layout-strip.php
 *
 * Exit codes: 0 clean, 1 findings.
 */

use Nebula\LayoutStrip\Model\StripLint;

$root = dirname(__DIR__);
// Load the linted code from this checkout, not the vendor copy (worktree vendor trap).
require $root . '/src/magento2-layout-strip/Model/StripRules.php';
require $root . '/src/magento2-layout-strip/Model/StripLint.php';

$modules = [];
$themeDirs = [];
$registrations = array_merge(
    glob($root . '/src/*/registration.php') ?: [],
    glob($root . '/vendor/*/module-*/registration.php') ?: []
);
foreach ($registrations as $registration) {
    if (preg_match("/ComponentRegistrar::MODULE,\\s*'([^']+)',\\s*__DIR__\\s*\\)/", (string) file_get_contents($registration), $m)) {
        $modules[$m[1]] = dirname($registration);
    }
    if (preg_match("/ComponentRegistrar::THEME,\\s*'frontend\\/([^']+)',\\s*__DIR__\\s*\\)/", (string) file_get_contents($registration), $m)) {
        $themeDirs[$m[1]] = dirname($registration);
    }
}

$themes = [];
foreach (array_keys($themeDirs) as $code) {
    $lineage = [];
    $current = $code;
    while ($current !== null && !in_array($current, $lineage, true)) {
        array_unshift($lineage, $current);
        $xml = isset($themeDirs[$current]) ? @simplexml_load_file($themeDirs[$current] . '/theme.xml') : false;
        $current = $xml !== false && isset($xml->parent) ? trim((string) $xml->parent) : null;
    }
    $themes[$code] = $lineage;
}

// Rules ship for modules the harness does not install (the harness holds a subset of Magento, and
// Nebula_Passkey belongs to another repository), which is by design: a rule for an absent module is inert.
$optional = [
    'Magento_ConfigurableProductSales', 'Magento_GroupedProduct', 'Magento_Robots', 'Magento_Sitemap',
    'Magento_Swagger', 'Magento_SwaggerWebapi', 'Magento_SwaggerWebapiAsync', 'Magento_Weee', 'Nebula_Passkey',
];

$findings = (new StripLint($modules, $optional, $themes))->lint();
foreach ($findings as $finding) {
    fwrite(STDERR, sprintf("[%s] %s\n", $finding['check'], $finding['message']));
}
echo $findings === [] ? "Layout strip rules are clean.\n" : count($findings) . " finding(s)\n";
exit($findings === [] ? 0 : 1);
