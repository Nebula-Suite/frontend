<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use DOMDocument;
use Nebula\LayoutStrip\Api\RuleProviderInterface;

/**
 * Which blocks of each module layout file survive the strip, read from source against generated output.
 *
 * The JSON form is a contract for CI diffs and later tooling: keys sorted, lists sorted, shape versioned
 * by FORMAT_VERSION. Change the shape only together with that constant and the README.
 */
class SurvivalReport
{
    public const FORMAT_VERSION = 2;

    public const STATUS_STRIPPED = 'stripped';
    public const STATUS_EXCLUDED = 'excluded';
    public const STATUS_MISSING = 'missing';

    /** @var array<string, array<string, array<string, array{status: string, dropped: array<string, true>, kept: array<string, true>, declared: array<string, true>, present: array<string, true>}>>> */
    private array $entries = [];

    /**
     * Record one module file that the strip rewrote.
     *
     * @param string $theme
     * @param string $module
     * @param string $fileName
     * @param string $source Original layout XML
     * @param string $generated Stripped layout XML
     * @param array<string, true> $declared Block names the rules keep in this file
     * @return void
     */
    public function addStripped(
        string $theme,
        string $module,
        string $fileName,
        string $source,
        string $generated,
        array $declared
    ): void {
        $before = self::names($source, ['block']);
        $after = self::names($generated, ['block']);
        $entry = &$this->entry($theme, $module, $fileName, self::STATUS_STRIPPED);
        $entry['dropped'] += array_diff_key($before, $after);
        $entry['kept'] += $after;
        $entry['declared'] += $declared;
        $entry['present'] += self::names($source, ['block', 'referenceBlock']);
    }

    /**
     * Record one module file that passes through untouched.
     *
     * @param string $theme
     * @param string $module
     * @param string $fileName
     * @return void
     */
    public function addExcluded(string $theme, string $module, string $fileName): void
    {
        $this->entry($theme, $module, $fileName, self::STATUS_EXCLUDED);
    }

    /**
     * Record kept block declarations for a module file that the theme does not collect at all.
     *
     * @param string $theme
     * @param string $module
     * @param string $fileName
     * @param array<string, true> $declared
     * @return void
     */
    public function addMissing(string $theme, string $module, string $fileName, array $declared): void
    {
        $entry = &$this->entry($theme, $module, $fileName, self::STATUS_MISSING);
        $entry['declared'] += $declared;
    }

    /**
     * Whether a module file was recorded for the theme.
     *
     * @param string $theme
     * @param string $module
     * @param string $fileName
     * @return bool
     */
    public function has(string $theme, string $module, string $fileName): bool
    {
        return isset($this->entries[$theme][$module][$fileName]);
    }

    /**
     * The report as nested arrays, every key and list sorted.
     *
     * @return array{version: int, ruleSchemaVersion: int, themes: array<string, array<string, array<string, array{status: string, dropped: list<string>, kept: list<string>, stale: list<string>}>>>}
     */
    public function toArray(): array
    {
        $themes = [];
        foreach ($this->entries as $theme => $modules) {
            foreach ($modules as $module => $files) {
                foreach ($files as $fileName => $entry) {
                    $themes[$theme][$module][$fileName] = [
                        'status' => $entry['status'],
                        'dropped' => self::sorted($entry['dropped']),
                        'kept' => self::sorted($entry['kept']),
                        'stale' => self::sorted(array_diff_key($entry['declared'], $entry['present'])),
                    ];
                }
                ksort($themes[$theme][$module], SORT_STRING);
            }
            ksort($themes[$theme], SORT_STRING);
        }
        ksort($themes, SORT_STRING);

        return [
            'version' => self::FORMAT_VERSION,
            'ruleSchemaVersion' => RuleProviderInterface::SCHEMA_VERSION,
            'themes' => $themes,
        ];
    }

    /**
     * @return string
     */
    public function toJson(): string
    {
        $data = $this->toArray();
        // An empty theme map must still encode as an object, so consumers never see a list there.
        $data['themes'] = (object) $data['themes'];

        return json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ) . "\n";
    }

    /**
     * A file collected twice for one module (base and frontend area) merges into one entry; stripped wins,
     * and a declaration is stale only when no copy names the block.
     *
     * @param string $theme
     * @param string $module
     * @param string $fileName
     * @param string $status
     * @return array{status: string, dropped: array<string, true>, kept: array<string, true>, declared: array<string, true>, present: array<string, true>}
     */
    private function &entry(string $theme, string $module, string $fileName, string $status): array
    {
        $this->entries[$theme][$module][$fileName] ??= [
            'status' => $status,
            'dropped' => [],
            'kept' => [],
            'declared' => [],
            'present' => [],
        ];
        $entry = &$this->entries[$theme][$module][$fileName];
        if ($status === self::STATUS_STRIPPED) {
            $entry['status'] = $status;
        }

        return $entry;
    }

    /**
     * Names of the elements with the given tags; unnamed blocks cannot be kept, so they are not listed.
     *
     * @param string $xml
     * @param list<string> $tags
     * @return array<string, true>
     */
    private static function names(string $xml, array $tags): array
    {
        $document = new DOMDocument();
        if (trim($xml) === '' || !@$document->loadXML($xml)) {
            return [];
        }
        $names = [];
        foreach ($tags as $tag) {
            foreach ($document->getElementsByTagName($tag) as $node) {
                $name = $node->getAttribute('name');
                if ($name !== '') {
                    $names[$name] = true;
                }
            }
        }

        return $names;
    }

    /**
     * @param array<string, true> $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        $list = array_map('strval', array_keys($names));
        sort($list, SORT_STRING);

        return $list;
    }
}
