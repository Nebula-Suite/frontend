<?php

declare(strict_types=1);

/**
 * Pure helpers for bootstrap.php, in their own file so the selftest can load
 * them without running the bootstrap (which requires a Magento install).
 */

/**
 * Every module directory of the checkout, across both layouts the estate uses.
 *
 * Nebula-Admin keeps modules at code/<Vendor>/<Module>; nebula-pro keeps them at
 * packages/<package>/code/<Vendor>/<Module>. The pair matches what the consumers'
 * phpunit suites already glob, so the bootstrap and the suite agree about where
 * modules live. Globbing one of the two was nebula-dev-tools#6: a layout the glob
 * missed registered nothing, and every class fell through to the install.
 *
 * @return list<string> absolute module directories, sorted
 */
function nebula_bootstrap_module_dirs(string $checkoutRoot): array
{
    $dirs = array_merge(
        (array) glob($checkoutRoot . '/code/*/*', GLOB_ONLYDIR),
        (array) glob($checkoutRoot . '/packages/*/code/*/*', GLOB_ONLYDIR)
    );

    $dirs = array_values(array_filter($dirs, 'is_string'));
    sort($dirs);

    return $dirs;
}

/**
 * Where classes the bootstrap did not register will actually come from.
 *
 * Under a path repository the install's vendor entries are symlinks into working
 * trees, and those trees are on whatever branch they are on: a suite can silently
 * measure whatever a store-lock window is holding. Naming the resolved tree and
 * its HEAD turns that into a visible line (nebula-dev-tools#6).
 *
 * Both vendor directories are read: the storefront moved to `nebula/` on
 * 2026-09-21 while the admin Pro packages are still published under `qoliber/`.
 *
 * @return array<string, string|null> unique resolved repository root => branch
 *         (or short commit, or null when no .git was found), capped
 */
function nebula_bootstrap_fallthrough_targets(string $magentoRoot, int $cap = 4): array
{
    $targets = [];

    $entries = array_merge(
        (array) glob($magentoRoot . '/vendor/nebula/*'),
        (array) glob($magentoRoot . '/vendor/qoliber/*')
    );

    foreach ($entries as $entry) {
        if (!is_string($entry) || !is_link($entry)) {
            continue;
        }

        $resolved = realpath($entry);

        if ($resolved === false) {
            continue;
        }

        $repoRoot = nebula_bootstrap_repo_root($resolved);
        $key = $repoRoot ?? $resolved;

        if (array_key_exists($key, $targets)) {
            continue;
        }

        $targets[$key] = $repoRoot !== null ? nebula_bootstrap_head($repoRoot) : null;

        if (count($targets) >= $cap) {
            break;
        }
    }

    return $targets;
}

/**
 * Nearest ancestor (or the path itself) that carries a .git entry.
 */
function nebula_bootstrap_repo_root(string $path, int $maxDepth = 5): ?string
{
    $directory = $path;

    for ($i = 0; $i <= $maxDepth && $directory !== dirname($directory); $i++) {
        if (file_exists($directory . '/.git')) {
            return $directory;
        }

        $directory = dirname($directory);
    }

    return null;
}

/**
 * The branch a repository is on, from .git/HEAD; a short hash when detached;
 * null when HEAD cannot be read. Follows a gitdir pointer, so linked worktrees
 * answer too.
 */
function nebula_bootstrap_head(string $repoRoot): ?string
{
    $gitPath = $repoRoot . '/.git';

    if (is_file($gitPath)) {
        $pointer = (string) file_get_contents($gitPath);

        if (preg_match('/^gitdir:\s*(.+)$/m', $pointer, $matches) !== 1) {
            return null;
        }

        $gitPath = trim($matches[1]);

        if (!str_starts_with($gitPath, '/')) {
            $gitPath = $repoRoot . '/' . $gitPath;
        }
    }

    $headFile = $gitPath . '/HEAD';

    if (!is_file($headFile)) {
        return null;
    }

    $head = trim((string) file_get_contents($headFile));

    if (preg_match('#^ref:\s*refs/heads/(.+)$#', $head, $matches) === 1) {
        return $matches[1];
    }

    return $head !== '' ? substr($head, 0, 12) . ' (detached)' : null;
}
