<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The shop's shipping details (`product/shipping_details`): a JSON list of rows, one per country, each
 * with a shipping rate and the handling and transit days as ranges. The admin form posts the rows as one
 * JSON string; clean() is the only way a value reaches the database, and rows() reads it back through
 * the same rules, so a hand-edited row cannot reach the storefront either.
 */
class ShippingDetails
{
    public const MAX_ROWS = 30;
    public const MAX_RATE = 99999.99;
    public const MAX_DAYS = 99;

    /** The day ranges of a row: each one is a min and max key. */
    public const RANGES = [
        'handling' => ['handling_min', 'handling_max'],
        'transit' => ['transit_min', 'transit_max'],
    ];

    /**
     * The posted JSON as the JSON to store: invalid, empty and incomplete rows dropped, fields cleaned.
     * No row left (or not JSON) is empty, which inherits from the level above.
     */
    public static function clean(mixed $value): string
    {
        $rows = self::normalize($value);

        return $rows === [] ? '' : (string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The stored rows, cleaned again. A day value of -1 means not stated.
     *
     * @return list<array{country: string, rate: string, handling_min: int, handling_max: int, transit_min: int, transit_max: int}>
     */
    public static function rows(string $json): array
    {
        return self::normalize($json);
    }

    /**
     * @return list<array{country: string, rate: string, handling_min: int, handling_max: int, transit_min: int, transit_max: int}>
     */
    private static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            $value = trim($value) === '' ? [] : json_decode($value, true);
        }
        if (!is_array($value)) {
            return [];
        }

        $rows = [];
        foreach ($value as $row) {
            $row = is_array($row) ? self::row($row) : null;
            // One rate per country: the first row for a country wins.
            if ($row !== null && !isset($rows[$row['country']])) {
                $rows[$row['country']] = $row;
            }
            if (count($rows) === self::MAX_ROWS) {
                break;
            }
        }

        return array_values($rows);
    }

    /**
     * A row needs a country and a rate (0 is free shipping); anything less is dropped. Days are
     * optional per range: one side filled in is used for both, and a reversed range is turned around.
     *
     * @param array<mixed> $row
     * @return array{country: string, rate: string, handling_min: int, handling_max: int, transit_min: int, transit_max: int}|null
     */
    private static function row(array $row): ?array
    {
        $country = strtoupper(self::scalar($row['country'] ?? ''));
        $rate = str_replace(',', '.', self::scalar($row['rate'] ?? ''));
        $complete = preg_match('/^[A-Z]{2}$/', $country) === 1
            && preg_match('/^\d{1,5}(\.\d{1,2})?$/', $rate) === 1
            && (float) $rate <= self::MAX_RATE;
        if (!$complete) {
            return null;
        }

        $clean = ['country' => $country, 'rate' => number_format((float) $rate, 2, '.', '')];
        foreach (self::RANGES as [$minKey, $maxKey]) {
            $min = self::days($row[$minKey] ?? '');
            $max = self::days($row[$maxKey] ?? '');
            $min = $min < 0 ? $max : $min;
            $max = $max < 0 ? $min : $max;
            $clean[$minKey] = min($min, $max);
            $clean[$maxKey] = max($min, $max);
        }

        return $clean;
    }

    /**
     * Whole days from 0 to MAX_DAYS, else -1 (not stated).
     */
    private static function days(mixed $value): int
    {
        $value = self::scalar($value);

        return ctype_digit($value) && (int) $value <= self::MAX_DAYS ? (int) $value : -1;
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
