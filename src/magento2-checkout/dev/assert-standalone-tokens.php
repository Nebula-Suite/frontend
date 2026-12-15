<?php

/**
 * Fails when the checkout's view layer reads a theme token.
 *
 * Run as `php dev/assert-standalone-tokens.php` from the package dir (the CI guardrail does), or
 * require it for findThemeTokenReferences(). Plain PHP with no autoloader, because the guardrail job
 * installs nothing.
 */

declare(strict_types=1);

namespace Nebula\Checkout\Dev;

const BRIDGE_FILE = 'tokens.css';
const SCANNED_EXTENSIONS = ['css', 'phtml', 'js', 'ts'];

/**
 * Lists every var() in the view dir that names a custom property its file cannot reach.
 *
 * A file reaches what it declares itself and what the tokens.css bridge declares, since the layout
 * always loads the bridge. A declaration in an optional skin or another template is not in scope,
 * so it cannot make a theme token pass. The bridge itself may read a theme token when it gives a
 * literal fallback.
 *
 * @param string $viewDir The package's view dir, or any dir laid out like one
 * @return list<string> One "relative/path: problem" line per offending reference
 */
function findThemeTokenReferences(string $viewDir): array
{
    /** @var array<string, string> $sources relative path => source without comments */
    $sources = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewDir, \FilesystemIterator::SKIP_DOTS));
    /** @var \SplFileInfo $file */
    foreach ($files as $file) {
        $path = $file->getPathname();
        if (str_contains($path, '/node_modules/') || !in_array($file->getExtension(), SCANNED_EXTENSIONS, true)) {
            continue;
        }
        $relative = substr($path, strlen(rtrim($viewDir, '/')) + 1);
        $sources[$relative] = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($path));
    }
    ksort($sources);

    $bridge = [];
    foreach ($sources as $relative => $source) {
        if (basename($relative) === BRIDGE_FILE) {
            $bridge += declaredProperties($source);
        }
    }

    $problems = [];
    foreach ($sources as $relative => $source) {
        $reachable = $bridge + declaredProperties($source);
        preg_match_all('/var\(\s*(--[\w-]+)\s*(,)?/', $source, $references, PREG_SET_ORDER);
        foreach ($references as $reference) {
            $name = $reference[1];
            if (isset($reachable[$name])) {
                continue;
            }
            if (basename($relative) !== BRIDGE_FILE) {
                $problems[] = "$relative: var($name) is not declared in this file or the tokens.css bridge";
            } elseif (($reference[2] ?? '') === '') {
                $problems[] = "$relative: var($name) reads a theme token without a fallback";
            }
        }
    }

    return array_values(array_unique($problems));
}

/**
 * Collects the custom properties a source declares.
 *
 * @param string $source Source without comments
 * @return array<string, int> Property name => index, for isset() lookups
 */
function declaredProperties(string $source): array
{
    preg_match_all('/(?<![\w-])(--[\w-]+)\s*:/', $source, $matches);

    return array_flip($matches[1]);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $problems = findThemeTokenReferences($argv[1] ?? dirname(__DIR__) . '/view');
    if ($problems !== []) {
        fwrite(STDERR, "magento2-checkout must not read theme tokens outside the tokens.css bridge:\n  "
            . implode("\n  ", $problems) . "\n");
        exit(1);
    }
    echo "ok, no theme tokens outside the tokens.css bridge\n";
}
