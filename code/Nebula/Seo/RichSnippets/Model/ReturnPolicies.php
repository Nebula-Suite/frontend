<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The shop's return policies (`organization/return_policies`): a JSON list of rows, one per country,
 * each with a return policy category, the return window in days, a return method and who pays the
 * return. The admin form posts the rows as one JSON string; clean() is the only way a value reaches the
 * database, and rows() reads it back through the same rules, so a hand-edited row cannot reach the
 * storefront either.
 */
class ReturnPolicies
{
    public const MAX_ROWS = 30;
    public const MAX_DAYS = 3650;

    public const CATEGORY_FINITE = 'MerchantReturnFiniteReturnWindow';
    public const CATEGORY_UNLIMITED = 'MerchantReturnUnlimitedWindow';
    public const CATEGORY_NOT_PERMITTED = 'MerchantReturnNotPermitted';
    public const CATEGORIES = [self::CATEGORY_FINITE, self::CATEGORY_UNLIMITED, self::CATEGORY_NOT_PERMITTED];
    public const METHODS = ['ReturnByMail', 'ReturnInStore', 'ReturnAtKiosk'];
    public const FEES = ['FreeReturn', 'ReturnFeesCustomerResponsibility'];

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
     * The stored rows, cleaned again.
     *
     * @return list<array{country: string, category: string, days: int, method: string, fees: string}>
     */
    public static function rows(string $json): array
    {
        return self::normalize($json);
    }

    /**
     * @return list<array{country: string, category: string, days: int, method: string, fees: string}>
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
            // One policy per country: the first row for a country wins.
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
     * A row needs a country and a category, and a finite window needs its days; anything less is
     * dropped. A country that permits no returns keeps no days, method or fees.
     *
     * @param array<mixed> $row
     * @return array{country: string, category: string, days: int, method: string, fees: string}|null
     */
    private static function row(array $row): ?array
    {
        $country = strtoupper(self::scalar($row['country'] ?? ''));
        $category = self::choice($row['category'] ?? '', self::CATEGORIES);
        $days = self::scalar($row['days'] ?? '');
        $days = ctype_digit($days) && (int) $days >= 1 && (int) $days <= self::MAX_DAYS ? (int) $days : 0;

        $complete = preg_match('/^[A-Z]{2}$/', $country) === 1 && $category !== ''
            && ($category !== self::CATEGORY_FINITE || $days > 0);
        if (!$complete) {
            return null;
        }
        if ($category === self::CATEGORY_NOT_PERMITTED) {
            return ['country' => $country, 'category' => $category, 'days' => 0, 'method' => '', 'fees' => ''];
        }

        return [
            'country' => $country,
            'category' => $category,
            'days' => $category === self::CATEGORY_FINITE ? $days : 0,
            'method' => self::choice($row['method'] ?? '', self::METHODS),
            'fees' => self::choice($row['fees'] ?? '', self::FEES),
        ];
    }

    /**
     * @param list<string> $choices
     */
    private static function choice(mixed $value, array $choices): string
    {
        $value = self::scalar($value);

        return in_array($value, $choices, true) ? $value : '';
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
