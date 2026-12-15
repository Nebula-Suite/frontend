<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use DOMDocument;
use DOMElement;

/**
 * Static checks on the layout strip rules that modules declare, for CI.
 *
 * It reads di.xml and layout files straight from the module directories, so it needs no Magento
 * bootstrap and no shop. Rules merge as Magento would for the global scope, which is the scope the
 * build runs in. The checks run once on the global rules and once per theme lineage given, so theme
 * scoped rules and module modes are judged the way the strip applies them to that theme.
 */
class StripLint
{
    public const CHECK_AREA_SCOPE = 'area-scope';
    public const CHECK_PARENT_DROPPED = 'parent-dropped';
    public const CHECK_UNKNOWN_MODULE = 'unknown-module';
    public const CHECK_LOST_SWAP = 'lost-swap';

    private const RULES_TYPE = 'Nebula\LayoutStrip\Model\StripRules';
    private const RULE_ARGUMENTS = [
        'excludedFiles',
        'keptBlocks',
        'strategies',
        'excludedFilePatterns',
        'keptBlocksAnywhere',
        'keptShellAttributes',
        'moduleModes',
        'themeRules',
    ];
    private const MODULE_KEYED_ARGUMENTS = ['excludedFiles', 'keptBlocks', 'keptShellAttributes', 'moduleModes'];
    private const SHELL_ATTRIBUTES = ['class', 'template'];
    private const LAYOUT_DIRS = ['view/base/layout', 'view/frontend/layout'];

    /**
     * @param array<string, string> $modules Installed module name => directory
     * @param list<string> $optionalModules Modules rules may name without them being installed
     * @param array<string, list<string>> $themes Theme code => lineage, ancestors first and the theme last
     */
    public function __construct(
        private readonly array $modules,
        private readonly array $optionalModules = [],
        private readonly array $themes = []
    ) {
    }

    /**
     * Run every check.
     *
     * @return list<array{check: string, message: string}>
     */
    public function lint(): array
    {
        $global = array_fill_keys(self::RULE_ARGUMENTS, []);
        $findings = [];
        $names = array_keys($this->modules);
        sort($names, SORT_STRING);
        foreach ($names as $module) {
            $dir = $this->modules[$module];
            foreach (self::RULE_ARGUMENTS as $argument) {
                $global[$argument] = array_replace_recursive(
                    $global[$argument],
                    self::readArgument($dir . '/etc/di.xml', $argument)
                );
            }
            foreach (glob($dir . '/etc/*/di.xml') ?: [] as $scoped) {
                foreach (self::RULE_ARGUMENTS as $argument) {
                    if (self::readArgument($scoped, $argument) !== []) {
                        $findings[] = $this->finding(
                            self::CHECK_AREA_SCOPE,
                            sprintf(
                                '%s sets %s for the layout strip in etc/%s/di.xml, but the build runs in global scope and never merges it. Move it to etc/di.xml.',
                                $module,
                                $argument,
                                basename(dirname($scoped))
                            )
                        );
                    }
                }
            }
        }

        $rules = new StripRules(
            $global['excludedFiles'],
            $global['keptBlocks'],
            [],
            $global['excludedFilePatterns'],
            $global['keptBlocksAnywhere'],
            $global['keptShellAttributes'],
            $global['moduleModes'],
            $global['themeRules']
        );
        $findings = array_merge($findings, $this->checkUnknownModules($global));
        $globalFindings = $this->checkRules($rules, []);
        $findings = array_merge($findings, $globalFindings);
        $seen = array_fill_keys(array_column($globalFindings, 'message'), true);
        $themes = $this->themes;
        ksort($themes);
        foreach ($themes as $code => $lineage) {
            foreach ($this->checkRules($rules, $lineage) as $finding) {
                if (isset($seen[$finding['message']])) {
                    continue;
                }
                $seen[$finding['message']] = true;
                $findings[] = $this->finding($finding['check'], sprintf('Theme %s: %s', $code, $finding['message']));
            }
        }
        usort($findings, static fn (array $a, array $b): int => [$a['check'], $a['message']] <=> [$b['check'], $b['message']]);

        return $findings;
    }

    /**
     * The checks that depend on how rules resolve, for one theme lineage.
     *
     * @param StripRules $rules
     * @param list<string> $lineage Theme codes, ancestors first; empty for the global rules
     * @return list<array{check: string, message: string}>
     */
    private function checkRules(StripRules $rules, array $lineage): array
    {
        return array_merge($this->checkParentsDropped($rules, $lineage), $this->checkLostSwaps($rules, $lineage));
    }

    /**
     * @param array<string, array<mixed>> $global Merged rule arguments
     * @return list<array{check: string, message: string}>
     */
    private function checkUnknownModules(array $global): array
    {
        $sets = [];
        foreach (array_merge(self::MODULE_KEYED_ARGUMENTS, ['strategies']) as $argument) {
            $sets[$argument] = $global[$argument];
        }
        foreach ($global['themeRules'] as $theme => $themeRules) {
            foreach (self::MODULE_KEYED_ARGUMENTS as $argument) {
                if (is_array($themeRules) && is_array($themeRules[$argument] ?? null)) {
                    $sets[sprintf('themeRules %s %s', $theme, $argument)] = $themeRules[$argument];
                }
            }
        }
        $findings = [];
        foreach ($sets as $argument => $entries) {
            foreach ($entries as $module => $files) {
                if (isset($this->modules[$module]) || in_array($module, $this->optionalModules, true) || !self::hasEnabled($files)) {
                    continue;
                }
                $findings[] = $this->finding(
                    self::CHECK_UNKNOWN_MODULE,
                    sprintf('%s names module %s, which is not installed.', $argument, $module)
                );
            }
        }

        return $findings;
    }

    /**
     * Whether the strip changes the structure of a module file; `pass` and `assetsOnly` keep it whole.
     *
     * @param StripRules $rules
     * @param string $module
     * @param string $fileName
     * @param list<string> $lineage
     * @return bool
     */
    private static function isStripped(StripRules $rules, string $module, string $fileName, array $lineage): bool
    {
        return $rules->getMode($module, $lineage) === StripRules::MODE_STRIP
            && !$rules->isExcluded($module, $fileName, $lineage);
    }

    /**
     * A kept block inside a block that is not kept goes with its parent.
     *
     * @param StripRules $rules
     * @param list<string> $lineage
     * @return list<array{check: string, message: string}>
     */
    private function checkParentsDropped(StripRules $rules, array $lineage): array
    {
        $findings = [];
        foreach ($rules->getKeptBlockDeclarations($lineage) as $module => $files) {
            foreach ($files as $fileName => $declared) {
                $document = $this->load($module, $fileName);
                if ($document === null || !self::isStripped($rules, $module, $fileName, $lineage)) {
                    continue;
                }
                $kept = $rules->getKeptBlocks($module, $fileName, $lineage);
                foreach ($document->getElementsByTagName('block') as $block) {
                    if (!isset($declared[$block->getAttribute('name')])) {
                        continue;
                    }
                    for ($parent = $block->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
                        if ($parent->nodeName === 'block' && !isset($kept[$parent->getAttribute('name')])) {
                            $findings[] = $this->finding(
                                self::CHECK_PARENT_DROPPED,
                                sprintf(
                                    '%s %s keeps block %s, but its parent block %s is dropped. Keep the parent too.',
                                    $module,
                                    $fileName,
                                    $block->getAttribute('name'),
                                    $parent->getAttribute('name') ?: '(unnamed)'
                                )
                            );
                            break;
                        }
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * A referenceBlock that changes a block kept elsewhere is reduced to a shell in a file that does not keep it.
     *
     * @param StripRules $rules
     * @param list<string> $lineage
     * @return list<array{check: string, message: string}>
     */
    private function checkLostSwaps(StripRules $rules, array $lineage): array
    {
        $kept = $rules->getAllKeptBlocks($lineage);
        $findings = [];
        foreach ($this->modules as $module => $dir) {
            foreach (self::LAYOUT_DIRS as $layoutDir) {
                foreach (glob($dir . '/' . $layoutDir . '/*.xml') ?: [] as $path) {
                    $fileName = basename($path);
                    if (!self::isStripped($rules, $module, $fileName, $lineage)) {
                        continue;
                    }
                    $document = self::parse($path);
                    if ($document === null) {
                        continue;
                    }
                    $here = $rules->getKeptBlocks($module, $fileName, $lineage);
                    $shells = $rules->getShellAttributeBlocks($module, $fileName, $lineage);
                    foreach ($document->getElementsByTagName('referenceBlock') as $reference) {
                        $name = $reference->getAttribute('name');
                        $shell = $shells === true || isset($shells[$name]);
                        if (isset($kept[$name]) && !isset($here[$name]) && self::carriesChange($reference, $here, $shell)) {
                            $findings[] = $this->finding(
                                self::CHECK_LOST_SWAP,
                                sprintf(
                                    '%s %s changes kept block %s in a referenceBlock the strip reduces to a shell. Keep %s in this file or exclude the file.',
                                    $module,
                                    $fileName,
                                    $name,
                                    $name
                                )
                            );
                        }
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * Whether the strip would lose something from this reference: attributes other than name and remove
     * (and class and template when the reference keeps them as a shell), or children other than kept blocks.
     *
     * @param DOMElement $reference
     * @param array<string, true> $kept
     * @param bool $shell Whether the reference keeps its shell attributes
     * @return bool
     */
    private static function carriesChange(DOMElement $reference, array $kept, bool $shell): bool
    {
        $allowed = $shell ? ['name', 'remove', ...self::SHELL_ATTRIBUTES] : ['name', 'remove'];
        foreach ($reference->attributes ?? [] as $attribute) {
            if (!in_array($attribute->nodeName, $allowed, true)) {
                return true;
            }
        }
        foreach ($reference->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            if ($child->nodeName !== 'block' || !isset($kept[$child->getAttribute('name')])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $module
     * @param string $fileName
     * @return DOMDocument|null The module's source layout file, or null when it has none
     */
    private function load(string $module, string $fileName): ?DOMDocument
    {
        foreach (self::LAYOUT_DIRS as $layoutDir) {
            $path = ($this->modules[$module] ?? '') . '/' . $layoutDir . '/' . $fileName;
            if (is_file($path)) {
                return self::parse($path);
            }
        }

        return null;
    }

    /**
     * @param string $path
     * @return DOMDocument|null
     */
    private static function parse(string $path): ?DOMDocument
    {
        $document = new DOMDocument();

        return @$document->load($path) ? $document : null;
    }

    /**
     * One argument of the StripRules type in a di.xml, as nested arrays with string or bool leaves.
     *
     * @param string $diFile
     * @param string $argument
     * @return array<string, mixed>
     */
    private static function readArgument(string $diFile, string $argument): array
    {
        $document = is_file($diFile) ? self::parse($diFile) : null;
        if ($document === null) {
            return [];
        }
        $result = [];
        foreach ($document->getElementsByTagName('type') as $type) {
            if (ltrim($type->getAttribute('name'), '\\') !== self::RULES_TYPE) {
                continue;
            }
            foreach ($type->getElementsByTagName('argument') as $node) {
                if ($node->getAttribute('name') === $argument && $node->parentNode?->parentNode === $type) {
                    $result = array_replace_recursive($result, self::readItems($node));
                }
            }
        }

        return $result;
    }

    /**
     * @param DOMElement $node
     * @return array<string, mixed>
     */
    private static function readItems(DOMElement $node): array
    {
        $items = [];
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->nodeName !== 'item') {
                continue;
            }
            $key = $child->getAttribute('name');
            $items[$key] = $child->getAttribute('xsi:type') === 'array'
                ? self::readItems($child)
                : trim($child->textContent);
        }

        return $items;
    }

    /**
     * @param mixed $value Nested rule entries
     * @return bool
     */
    private static function hasEnabled(mixed $value): bool
    {
        if (!is_array($value)) {
            return StripRules::isOn($value);
        }
        foreach ($value as $entry) {
            if (self::hasEnabled($entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $check
     * @param string $message
     * @return array{check: string, message: string}
     */
    private function finding(string $check, string $message): array
    {
        return ['check' => $check, 'message' => $message];
    }
}
