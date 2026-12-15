<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../dev/assert-standalone-tokens.php';

/**
 * The CSS half of the standalone promise.
 *
 * The package may read a theme token in exactly one place: the `tokens.css` bridge, and only with a
 * literal fallback, so it still renders on a theme that emits no such token. Everywhere else a
 * `var()` must name a custom property the package declares itself. The composer guardrail cannot see
 * any of this, so a `var(--select-icon)` in `checkout.css` used to ship green.
 */
class StandaloneTokensTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/nebula-checkout-tokens-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/web/css', 0777, true);
        mkdir($this->dir . '/templates', 0777, true);
    }

    protected function tearDown(): void
    {
        /** @var \SplFileInfo $entry */
        foreach (
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            ) as $entry
        ) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->dir);
    }

    public function testTheShippedViewReadsNoThemeToken(): void
    {
        self::assertSame([], \Nebula\Checkout\Dev\findThemeTokenReferences(__DIR__ . '/../../view'));
    }

    /**
     * @return array<string, array{array<string, string>, list<string>}>
     */
    public static function cases(): array
    {
        $tokens = ['web/css/tokens.css' => ':root { --checkout-fg: var(--color-fg, #111); }'];

        return [
            'bridge with fallback' => [$tokens + ['web/css/checkout.css' => '.a { color: var(--checkout-fg); }'], []],
            'bridge without fallback' => [
                ['web/css/tokens.css' => ':root { --checkout-fg: var(--color-fg); }'],
                ['web/css/tokens.css: var(--color-fg) reads a theme token without a fallback'],
            ],
            'theme token in a skin' => [
                $tokens + ['web/css/checkout.css' => '.a { background: var(--select-icon, none); }'],
                ['web/css/checkout.css: var(--select-icon) is not declared in this file or the tokens.css bridge'],
            ],
            'theme token in a template' => [
                $tokens + ['templates/page.phtml' => '<div style="gap: var(--size-4)"></div>'],
                ['templates/page.phtml: var(--size-4) is not declared in this file or the tokens.css bridge'],
            ],
            'local property declared inline' => [
                $tokens + ['templates/page.phtml' => '<div style="--bar: 50%; width: var(--bar)"></div>'],
                [],
            ],
            'token named in a comment' => [$tokens + ['web/css/checkout.css' => '/* var(--color-fg) */'], []],
            'skin reads a knob it declares' => [
                $tokens + [
                    'web/css/checkout.fylgja.css' => ':root { --checkout-hue: 265; }'
                        . ' .a { color: oklch(0.5 0.1 var(--checkout-hue)); }',
                ],
                [],
            ],
            'base skin reads a knob only an optional skin declares' => [
                $tokens + [
                    'web/css/checkout.css' => '.a { color: oklch(0.5 0.1 var(--checkout-hue)); }',
                    'web/css/checkout.fylgja.css' => ':root { --checkout-hue: 265; }',
                ],
                ['web/css/checkout.css: var(--checkout-hue) is not declared in this file or the tokens.css bridge'],
            ],
            'theme token another template declares' => [
                $tokens + [
                    'templates/banner.phtml' => '<div style="--color-fg: red"></div>',
                    'web/css/checkout.css' => '.a { color: var(--color-fg); }',
                ],
                ['web/css/checkout.css: var(--color-fg) is not declared in this file or the tokens.css bridge'],
            ],
        ];
    }

    /**
     * @param array<string, string> $files Relative path => contents
     * @param list<string> $expected
     */
    #[DataProvider('cases')]
    public function testFindsThemeTokenReferences(array $files, array $expected): void
    {
        foreach ($files as $relative => $contents) {
            file_put_contents($this->dir . '/' . $relative, $contents);
        }

        self::assertSame($expected, \Nebula\Checkout\Dev\findThemeTokenReferences($this->dir));
    }
}
