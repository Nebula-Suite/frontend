<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The product attributes printed as `additionalProperty` (`product/additional_properties`): one line
 * per attribute, `code` for a text value or `code:UNIT` for a number with a UN/CEFACT unit code
 * (`dikte_decimal:MMT`). clean() is the only way a value reaches the database, and rows() reads it
 * back through the same rules, so a hand-edited value cannot reach the storefront either.
 */
class AdditionalProperties
{
    public const MAX_ROWS = 20;

    private const LINE_PATTERN = '/^([a-z][a-z0-9_]{0,59})(?:\s*:\s*([A-Z0-9]{3}))?$/';

    /**
     * The posted text as the text to store: one `code` or `code:UNIT` per line, invalid lines,
     * unknown units and repeated codes dropped. Nothing left is empty, which inherits.
     */
    public static function clean(mixed $value): string
    {
        $lines = array_map(
            static fn (array $row): string => $row['unit'] === '' ? $row['attribute'] : $row['attribute'] . ':' . $row['unit'],
            self::normalize($value)
        );

        return implode("\n", $lines);
    }

    /**
     * The stored rows, cleaned again.
     *
     * @return list<array{attribute: string, unit: string}>
     */
    public static function rows(string $value): array
    {
        return self::normalize($value);
    }

    /**
     * @return list<array{attribute: string, unit: string}>
     */
    private static function normalize(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }
        $rows = [];
        foreach (preg_split('/[\r\n,]+/', $value) ?: [] as $line) {
            if (preg_match(self::LINE_PATTERN, trim($line), $match) !== 1) {
                continue;
            }
            $unit = $match[2] ?? '';
            if (isset($rows[$match[1]]) || ($unit !== '' && !in_array($unit, Config::UNITS, true))) {
                continue;
            }
            $rows[$match[1]] = ['attribute' => $match[1], 'unit' => $unit];
            if (count($rows) === self::MAX_ROWS) {
                break;
            }
        }

        return array_values($rows);
    }
}
