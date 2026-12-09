<?php

declare(strict_types=1);

namespace Nebula\CspUtilities\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Static CSP-compatibility auditor for Alpine/Magento templates.
 *
 * Flags the constructs that actually break under the strict `@alpinejs/csp`
 * build or an inline-free policy. NOTE: @alpinejs/csp 3.15 supports the FULL
 * expression grammar (ternaries, operators, method calls WITH arguments,
 * member/bracket access) — so compound expressions are NOT breakers and are not
 * flagged. Only three directive-level things throw in the CSP build: an inline
 * `x-data` (args/object instead of a bare component name), the `x-html`
 * directive, and any Alpine expression on an `<iframe>` or `<script>` element.
 * The remaining checks cover inline scripts/styles for the script-src/style-src
 * policies. `--strict` gives a CI gate (style-src findings are advisory — P1).
 */
class CspAudit extends Command
{
    /** Alpine attributes whose value is an evaluated expression. */
    private const EXPR_ATTR =
        '(?:x-(?:show|if|text|html|model|effect|init|data)|x-bind:[\w-]+|x-on:[\w.:-]+|@[\w.:-]+|:[\w-]+)';

    /** Categories that are advisory only (do not fail --strict): the deferred style-src work. */
    private const ADVISORY = ['inline-style-tag', 'dynamic-style-attr'];

    private const CATEGORIES = [
        'x-data-args' => 'x-data with arguments or an inline object → register the component by name and seed state from a JSON island in init()',
        'x-html' => 'x-html is prohibited in the CSP build → use a custom directive (x-nfthtml) that sets innerHTML from a bare property',
        'alpine-on-iframe' => 'Alpine expression on an <iframe> throws in the CSP build → use x-ref + x-ignore and set attributes imperatively',
        'alpine-on-script' => 'Alpine expression on a <script> throws in the CSP build → move the logic off the script element',
        'inline-script' => 'Inline <script> not via $secureRenderer / InlineScript wrapper → route through the wrapper (hash-safe)',
        'event-handler' => 'Native on*= handler or javascript: URL → use an Alpine @event',
        'inline-style-tag' => 'Inline <style> tag (style-src, P1) → external CSS or hashed style',
        'dynamic-style-attr' => 'Dynamic style="" attribute (style-src, P1) → data-attr + CSS',
    ];

    public function __construct(
        private readonly ComponentRegistrar $componentRegistrar,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:storefront:csp-audit');
        $this->setDescription('Audit .phtml for strict-CSP incompatibilities (Alpine eval, inline script/style).');
        $this->addArgument(
            'path',
            InputArgument::OPTIONAL,
            'Directory to scan. Defaults to the Nebula Storefront theme + nft-core module.'
        );
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Return a non-zero exit code if any finding is present (CI gate).');
        $this->addOption('by-file', null, InputOption::VALUE_NONE, 'Group the report by file instead of by category.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $paths = $this->resolvePaths((string) $input->getArgument('path'));
        if (!$paths) {
            $output->writeln('<error>Nothing to scan (path not found / theme+module not registered).</error>');
            return Command::FAILURE;
        }

        $findings = [];
        $fileCount = 0;
        foreach ($paths as $root) {
            foreach ($this->phtmlFiles($root) as $file) {
                $fileCount++;
                foreach ($this->scanFile($file) as $finding) {
                    $findings[] = $finding;
                }
            }
        }

        $this->report($output, $findings, $fileCount, (bool) $input->getOption('by-file'));

        // --strict fails on hard CSP-build breakers only; style-src findings (P1)
        // are advisory and do not fail the gate.
        $hard = array_filter($findings, static fn (array $f): bool => !in_array($f['category'], self::ADVISORY, true));
        if ($hard && $input->getOption('strict')) {
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }

    /**
     * @return string[]
     */
    private function resolvePaths(string $arg): array
    {
        if ($arg !== '') {
            return is_dir($arg) ? [rtrim($arg, '/')] : [];
        }
        $paths = [];
        // The SHIPPED theme, deliberately not the active chain (T-06): the no-argument audit
        // covers the sources this stack ships. A child theme's own templates are audited by
        // pointing the path argument at them.
        $theme = $this->componentRegistrar->getPath(ComponentRegistrar::THEME, 'frontend/Nebula/Storefront');
        if ($theme) {
            $paths[] = $theme;
        }
        $module = $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, 'Nebula_StorefrontCore');
        if ($module) {
            $paths[] = $module;
        }
        return $paths;
    }

    /**
     * @return iterable<string>
     */
    private function phtmlFiles(string $root): iterable
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile() && $file->getExtension() === 'phtml') {
                yield $file->getPathname();
            }
        }
    }

    /**
     * @return array<int, array{category:string, file:string, line:int, snippet:string}>
     */
    private function scanFile(string $file): array
    {
        // Blank out comments (PHP block/docblock + HTML) so mentions of <script>,
        // javascript:, etc. in documentation are not flagged. Newlines are kept so
        // line numbers stay accurate.
        $content = $this->stripComments((string) file_get_contents($file));
        $findings = [];

        // 1. Alpine attribute expressions.
        if (
            preg_match_all(
                '/(?<attr>' . self::EXPR_ATTR . ')\s*=\s*(?<q>["\'])(?<expr>.*?)(?<!\\\\)\k<q>/s',
                $content,
                $m,
                PREG_OFFSET_CAPTURE | PREG_SET_ORDER
            )
        ) {
            foreach ($m as $hit) {
                $attr = $hit['attr'][0];
                $expr = trim($hit['expr'][0]);
                $category = $this->classifyExpression($attr, $expr);
                if ($category !== null) {
                    $findings[] = $this->finding($category, $file, $content, (int) $hit[0][1], $attr . '="' . $expr . '"');
                }
            }
        }

        // 2. Inline <script> not via $secureRenderer (source literals only; renderTag output is runtime).
        if (
            preg_match_all(
                '/<script\b(?![^>]*\bsrc=)(?![^>]*type=["\']application\/json)(?![^>]*type=["\']speculationrules)[^>]*>/i',
                $content,
                $m,
                PREG_OFFSET_CAPTURE | PREG_SET_ORDER
            )
        ) {
            foreach ($m as $hit) {
                $findings[] = $this->finding('inline-script', $file, $content, (int) $hit[0][1], trim($hit[0][0]));
            }
        }

        // 3. Inline <style> tags.
        if (preg_match_all('/<style\b[^>]*>/i', $content, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $findings[] = $this->finding('inline-style-tag', $file, $content, (int) $hit[0][1], trim($hit[0][0]));
            }
        }

        // 4. Dynamic style="" attributes (contain PHP output).
        if (preg_match_all('/style\s*=\s*(["\'])[^"\']*<\?[^"\']*\1/i', $content, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $findings[] = $this->finding('dynamic-style-attr', $file, $content, (int) $hit[0][1], trim($hit[0][0]));
            }
        }

        // 5. Native event handlers / javascript: URLs.
        if (preg_match_all('/(\bon[a-z]+\s*=\s*["\']|javascript:)/i', $content, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $findings[] = $this->finding('event-handler', $file, $content, (int) $hit[0][1], trim($hit[0][0]));
            }
        }

        // 6. Alpine expression on <iframe>/<script> — the CSP build THROWS. x-ref,
        //    x-ignore and x-cloak carry no evaluated expression, so they are allowed.
        foreach (['iframe' => 'alpine-on-iframe', 'script' => 'alpine-on-script'] as $tag => $category) {
            $pattern = '/<' . $tag
                . '\b[^>]*\s(?:x-(?!ignore\b|ref\b|cloak\b)[\w:.-]+|x-bind:[\w-]+|x-on:[\w.:-]+|@[\w.:-]+|:[\w-]+)\s*=[^>]*>/i';
            if (preg_match_all($pattern, $content, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($m as $hit) {
                    $findings[] = $this->finding($category, $file, $content, (int) $hit[0][1], trim($hit[0][0]));
                }
            }
        }

        return $findings;
    }

    /**
     * Return a category for an Alpine attribute that breaks the CSP build, or null
     * when it is safe. Only x-data (must be a bare component name) and x-html are
     * directive-level breakers — the CSP build's evaluator handles every other
     * expression form (ternaries, operators, method args, member/bracket access).
     */
    private function classifyExpression(string $attr, string $expr): ?string
    {
        if ($expr === '') {
            return null;
        }
        if ($attr === 'x-html' || $attr === 'x-bind:innerHTML') {
            return 'x-html';
        }
        if (!str_starts_with($attr, 'x-data')) {
            return null;
        }
        // x-data must be a bare registered component name. A whole-value PHP echo
        // of a dynamic component name renders to a bare name at runtime, so strip
        // PHP tags before judging: empty or a bare identifier is safe; anything
        // left with parens/braces/args is an inline x-data.
        $withoutPhp = trim((string) preg_replace('/<\?.*?\?>/s', '', $expr));

        return ($withoutPhp === '' || preg_match('/^[\w$]+$/', $withoutPhp)) ? null : 'x-data-args';
    }

    /**
     * Blank comments and CSP-wrapper-managed <script> regions, preserving newlines
     * so line numbers hold. A <script> written between $inline->begin() and
     * $inline->end() is emitted through the InlineScript view model (hash-safe),
     * so it must not be flagged as a raw inline script.
     */
    private function stripComments(string $s): string
    {
        $blank = static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]);
        $s = preg_replace_callback('/\/\*.*?\*\//s', $blank, $s) ?? $s;
        $s = preg_replace_callback('/<!--.*?-->/s', $blank, $s) ?? $s;
        return preg_replace_callback('/->begin\(\)\s*;.*?->end\(\)/s', $blank, $s) ?? $s;
    }

    /**
     * @return array{category:string, file:string, line:int, snippet:string}
     */
    private function finding(string $category, string $file, string $content, int $offset, string $snippet): array
    {
        $line = substr_count($content, "\n", 0, $offset) + 1;
        $snippet = preg_replace('/\s+/', ' ', $snippet) ?? $snippet;
        if (strlen($snippet) > 120) {
            $snippet = substr($snippet, 0, 117) . '...';
        }
        return ['category' => $category, 'file' => $file, 'line' => $line, 'snippet' => $snippet];
    }

    /**
     * @param array<int, array{category:string, file:string, line:int, snippet:string}> $findings
     */
    private function report(OutputInterface $output, array $findings, int $fileCount, bool $byFile): void
    {
        $output->writeln(sprintf("\n<info>Nebula Storefront CSP audit</info> — scanned %d .phtml file(s).", $fileCount));

        if (!$findings) {
            $output->writeln('<info>✓ No CSP-incompatible constructs found. Strict CSP is a config flag away.</info>');
            return;
        }

        $counts = [];
        foreach ($findings as $f) {
            $counts[$f['category']] = ($counts[$f['category']] ?? 0) + 1;
        }

        $output->writeln(sprintf("<comment>%d finding(s):</comment>", count($findings)));
        foreach (self::CATEGORIES as $cat => $hint) {
            if (isset($counts[$cat])) {
                $output->writeln(sprintf('  <comment>%-19s</comment> %3d  — %s', $cat, $counts[$cat], $hint));
            }
        }

        $output->writeln('');
        if ($byFile) {
            $grouped = [];
            foreach ($findings as $f) {
                $grouped[$f['file']][] = $f;
            }
            foreach ($grouped as $file => $rows) {
                $output->writeln('<info>' . $this->rel($file) . '</info>');
                foreach ($rows as $f) {
                    $output->writeln(sprintf('  %5d  [%s] %s', $f['line'], $f['category'], $f['snippet']));
                }
            }
        } else {
            foreach (self::CATEGORIES as $cat => $hint) {
                $rows = array_values(array_filter($findings, static fn ($f) => $f['category'] === $cat));
                if (!$rows) {
                    continue;
                }
                $output->writeln('<info>' . $cat . '</info>  <comment>(' . $hint . ')</comment>');
                foreach ($rows as $f) {
                    $output->writeln(sprintf('  %s:%d  %s', $this->rel($f['file']), $f['line'], $f['snippet']));
                }
                $output->writeln('');
            }
        }
    }

    private function rel(string $file): string
    {
        $pos = strpos($file, 'package-source/');
        if ($pos === false) {
            $pos = strpos($file, 'vendor/');
        }
        return $pos === false ? $file : substr($file, $pos);
    }
}
