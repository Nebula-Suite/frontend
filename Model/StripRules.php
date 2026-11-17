<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use Nebula\LayoutStrip\Api\LayoutDomStrategyInterface;
use Nebula\LayoutStrip\Api\RuleProviderInterface;

/**
 * Per module and file configuration of the layout strip.
 *
 * Exclusions and kept blocks are plain strings and booleans in di.xml, so a module can declare them
 * without depending on this package. An entry set to false is ignored, which lets a later di.xml
 * switch off an entry made elsewhere.
 *
 * Every rule can also be declared per theme code in `themeRules`. A theme's lineage (ancestors first, the
 * theme last) is layered over the global rules, so a child theme keeps more or less than its parent without
 * touching the module that owns the file. Queries take that lineage as their last argument.
 *
 * Rule providers add rules at build time, layered over the di.xml rules in key order.
 */
class StripRules
{
    public const MODE_STRIP = 'strip';
    public const MODE_PASS = 'pass';
    public const MODE_ASSETS_ONLY = 'assetsOnly';

    private const RULE_KEYS = [
        'excludedFiles',
        'keptBlocks',
        'excludedFilePatterns',
        'keptBlocksAnywhere',
        'keptShellAttributes',
        'moduleModes',
    ];

    /** @var array<string, array<string, mixed>> Merged rule sets, keyed by lineage */
    private array $merged = [];

    /** @var array<string, mixed>|null The di.xml rules with the provider rules layered over them */
    private ?array $provided = null;

    /**
     * @param array<string, array<string, bool|string>> $excludedFiles Module_Name => [file.xml => true]
     * @param array<string, array<string, array<string, bool|string>|bool>> $keptBlocks
     *        Module_Name => [file.xml => [block.name => true]]
     * @param array<string, array<string, LayoutDomStrategyInterface|bool|null>> $strategies
     *        Module_Name => [file.xml => strategy]
     * @param array<string, bool|string> $excludedFilePatterns file name glob => true, for every module
     * @param array<string, bool|string> $keptBlocksAnywhere block.name => true, kept in every module file
     * @param array<string, array<string, array<string, bool|string>|bool|string>> $keptShellAttributes
     *        Module_Name => [file.xml => true] or [file.xml => [block.name => true]]
     * @param array<string, bool|string> $moduleModes Module_Name => `strip` (default), `pass` or `assetsOnly`
     * @param array<string, array<string, array<string, mixed>>> $themeRules theme code => any of the rule
     *        arguments above except `strategies`, layered over the global rules for that theme and its children
     * @param array<string, RuleProviderInterface> $ruleProviders Rules supplied at build time, layered over the
     *        arguments above
     */
    public function __construct(
        private readonly array $excludedFiles = [],
        private readonly array $keptBlocks = [],
        private readonly array $strategies = [],
        private readonly array $excludedFilePatterns = [],
        private readonly array $keptBlocksAnywhere = [],
        private readonly array $keptShellAttributes = [],
        private readonly array $moduleModes = [],
        private readonly array $themeRules = [],
        private readonly array $ruleProviders = []
    ) {
    }

    /**
     * Whether a module file passes through untouched.
     *
     * @param string $module
     * @param string $fileName
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return bool
     */
    public function isExcluded(string $module, string $fileName, array $themes = []): bool
    {
        $rules = $this->rulesFor($themes);
        if ($this->getMode($module, $themes) === self::MODE_PASS) {
            return true;
        }
        if (self::isOn($rules['excludedFiles'][$module][$fileName] ?? false)) {
            return true;
        }
        foreach (array_keys(self::enabled($rules['excludedFilePatterns'])) as $pattern) {
            if (fnmatch($pattern, $fileName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Names of the blocks that survive the strip in one module file, including those kept anywhere.
     *
     * @param string $module
     * @param string $fileName
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return array<string, true>
     */
    public function getKeptBlocks(string $module, string $fileName, array $themes = []): array
    {
        return $this->getDeclaredKeptBlocks($module, $fileName, $themes)
            + self::enabled($this->rulesFor($themes)['keptBlocksAnywhere']);
    }

    /**
     * Names of the blocks declared kept for one module file, without those kept anywhere.
     *
     * A block kept anywhere need not appear in every file, so it cannot be judged stale per file.
     *
     * @param string $module
     * @param string $fileName
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return array<string, true>
     */
    public function getDeclaredKeptBlocks(string $module, string $fileName, array $themes = []): array
    {
        $names = $this->rulesFor($themes)['keptBlocks'][$module][$fileName] ?? [];

        return is_array($names) ? self::enabled($names) : [];
    }

    /**
     * Block references in one module file that keep their `class` and `template` as a shell.
     *
     * @param string $module
     * @param string $fileName
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return array<string, true>|true True for every reference in the file
     */
    public function getShellAttributeBlocks(string $module, string $fileName, array $themes = []): array|bool
    {
        $entry = $this->rulesFor($themes)['keptShellAttributes'][$module][$fileName] ?? false;
        if (is_array($entry)) {
            return self::enabled($entry);
        }

        return self::isOn($entry) ? true : [];
    }

    /**
     * Names of every kept block across all modules and files.
     *
     * A move in one file may carry a block kept in another, so moves are judged against this set.
     *

     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return array<string, true>
     */
    public function getAllKeptBlocks(array $themes = []): array
    {
        $rules = $this->rulesFor($themes);
        $all = self::enabled($rules['keptBlocksAnywhere']);
        foreach ($rules['keptBlocks'] as $files) {
            foreach ($files as $names) {
                if (is_array($names)) {
                    $all += self::enabled($names);
                }
            }
        }
        ksort($all);

        return $all;
    }

    /**
     * Every module file that declares kept blocks, with those block names.
     *

     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return array<string, array<string, array<string, true>>> Module_Name => [file.xml => [block.name => true]]
     */
    public function getKeptBlockDeclarations(array $themes = []): array
    {
        $declarations = [];
        foreach ($this->rulesFor($themes)['keptBlocks'] as $module => $files) {
            foreach ($files as $fileName => $names) {
                $enabled = is_array($names) ? self::enabled($names) : [];
                if ($enabled !== []) {
                    $declarations[(string) $module][(string) $fileName] = $enabled;
                }
            }
        }

        return $declarations;
    }

    /**
     * The special-case strategy for one module file, if any.
     *
     * @param string $module
     * @param string $fileName
     * @return LayoutDomStrategyInterface|null
     */
    public function getStrategy(string $module, string $fileName): ?LayoutDomStrategyInterface
    {
        $strategy = $this->strategies[$module][$fileName] ?? null;

        return $strategy instanceof LayoutDomStrategyInterface ? $strategy : null;
    }

    /**
     * A stable fingerprint of every rule that shapes the output of one module file.
     *
     * @param string $module
     * @param string $fileName
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return string
     */
    public function fingerprint(string $module, string $fileName, array $themes = []): string
    {
        $strategy = $this->getStrategy($module, $fileName);
        $kept = $this->getKeptBlocks($module, $fileName, $themes);
        ksort($kept);
        $shells = $this->getShellAttributeBlocks($module, $fileName, $themes);
        if (is_array($shells)) {
            ksort($shells);
            $shells = array_keys($shells);
        }

        return serialize([
            'kept' => array_keys($kept),
            'shells' => $shells,
            'carried' => array_keys($this->getAllKeptBlocks($themes)),
            'mode' => $this->getMode($module, $themes),
            'strategy' => $strategy !== null ? get_class($strategy) : null,
        ]);
    }

    /**
     * How the strip treats the files of one module: `strip` (default), `pass` or `assetsOnly`.
     *
     * `pass` leaves every file of the module untouched. `assetsOnly` keeps the structure and the blocks and
     * drops only the head assets (css, script and the like). An unknown or disabled value means `strip`.
     *
     * @param string $module
     * @param list<string> $themes Lineage of theme codes, ancestors first; empty for the global rules
     * @return string One of the MODE_ constants
     */
    public function getMode(string $module, array $themes = []): string
    {
        $mode = $this->rulesFor($themes)['moduleModes'][$module] ?? self::MODE_STRIP;
        if (!is_string($mode)) {
            return self::MODE_STRIP;
        }
        foreach ([self::MODE_PASS, self::MODE_ASSETS_ONLY] as $known) {
            if (strcasecmp(trim($mode), $known) === 0) {
                return $known;
            }
        }

        return self::MODE_STRIP;
    }

    /**
     * The global rules with the rules of each theme in the lineage layered over them, parent first.
     *
     * A child's entry replaces its parent's, so a child switches a parent entry off by setting it to false.
     *
     * @param list<string> $themes
     * @return array<string, array<string, mixed>>
     */
    private function rulesFor(array $themes): array
    {
        $key = implode('|', $themes);
        if (isset($this->merged[$key])) {
            return $this->merged[$key];
        }
        $provided = $this->provided();
        $rules = $provided;
        unset($rules['themeRules']);
        foreach ($themes as $code) {
            foreach (self::RULE_KEYS as $ruleKey) {
                $layer = $provided['themeRules'][$code][$ruleKey] ?? null;
                if (is_array($layer)) {
                    $rules[$ruleKey] = array_replace_recursive($rules[$ruleKey], $layer);
                }
            }
        }

        return $this->merged[$key] = $rules;
    }

    /**
     * The di.xml rules with the rules of every provider layered over them, in key order.
     *
     * @return array<string, mixed> The rule arguments by name, `themeRules` included
     */
    private function provided(): array
    {
        if ($this->provided !== null) {
            return $this->provided;
        }
        $rules = [
            'excludedFiles' => $this->excludedFiles,
            'keptBlocks' => $this->keptBlocks,
            'excludedFilePatterns' => $this->excludedFilePatterns,
            'keptBlocksAnywhere' => $this->keptBlocksAnywhere,
            'keptShellAttributes' => $this->keptShellAttributes,
            'moduleModes' => $this->moduleModes,
            'themeRules' => $this->themeRules,
        ];
        $providers = $this->ruleProviders;
        ksort($providers, SORT_STRING);
        foreach ($providers as $provider) {
            if (!$provider instanceof RuleProviderInterface) {
                continue;
            }
            $layers = $provider->getRules();
            foreach ([...self::RULE_KEYS, 'themeRules'] as $ruleKey) {
                if (is_array($layers[$ruleKey] ?? null)) {
                    $rules[$ruleKey] = array_replace_recursive($rules[$ruleKey], $layers[$ruleKey]);
                }
            }
        }

        return $this->provided = $rules;
    }

    /**
     * @param array<string, bool|string> $flags
     * @return array<string, true>
     */
    private static function enabled(array $flags): array
    {
        $result = [];
        foreach ($flags as $name => $flag) {
            if (self::isOn($flag)) {
                $result[(string) $name] = true;
            }
        }

        return $result;
    }

    /**
     * Interpret a di.xml flag; `xsi:type="boolean"` gives a bool, `xsi:type="string"` a string.
     *
     * @param mixed $flag
     * @return bool
     */
    public static function isOn(mixed $flag): bool
    {
        if (is_string($flag)) {
            return !in_array(strtolower(trim($flag)), ['', '0', 'false', 'no', 'off'], true);
        }

        return (bool) $flag;
    }
}
