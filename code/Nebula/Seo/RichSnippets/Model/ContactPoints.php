<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The Organization's contact points (`organization/contact_points`): a JSON list of rows, each with a
 * contact type, a phone and/or e-mail, the areas served and the languages spoken. The admin form posts
 * the rows as one JSON string; clean() is the only way a value reaches the database, and rows() reads
 * it back through the same rules, so a hand-edited row cannot reach the storefront either.
 */
class ContactPoints
{
    public const MAX_ROWS = 10;
    public const MAX_LIST_ITEMS = 20;

    /** Free text fields and their length. */
    private const TEXT_LENGTHS = [
        'contact_type' => 60,
        'telephone' => 30,
    ];
    private const LIST_ITEM_LENGTH = 60;
    public const TELEPHONE_PATTERN = '/^\+?[0-9][0-9 ().\/-]{2,29}$/';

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
     * @return list<array{contact_type: string, telephone: string, email: string, area_served: list<string>, available_language: list<string>}>
     */
    public static function rows(string $json): array
    {
        return self::normalize($json);
    }

    /**
     * @return list<array{contact_type: string, telephone: string, email: string, area_served: list<string>, available_language: list<string>}>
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
            if ($row !== null) {
                $rows[] = $row;
            }
            if (count($rows) === self::MAX_ROWS) {
                break;
            }
        }

        return $rows;
    }

    /**
     * A row needs a contact type and a way to reach it (phone or e-mail); anything less is dropped.
     *
     * @param array<mixed> $row
     * @return array{contact_type: string, telephone: string, email: string, area_served: list<string>, available_language: list<string>}|null
     */
    private static function row(array $row): ?array
    {
        $telephone = self::text($row['telephone'] ?? '', self::TEXT_LENGTHS['telephone']);
        $email = trim(is_scalar($row['email'] ?? null) ? (string) $row['email'] : '');
        $clean = [
            'contact_type' => self::text($row['contact_type'] ?? '', self::TEXT_LENGTHS['contact_type']),
            'telephone' => preg_match(self::TELEPHONE_PATTERN, $telephone) === 1 ? $telephone : '',
            'email' => strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '',
            'area_served' => self::list($row['area_served'] ?? []),
            'available_language' => self::list($row['available_language'] ?? []),
        ];

        if ($clean['contact_type'] === '' || ($clean['telephone'] === '' && $clean['email'] === '')) {
            return null;
        }

        return $clean;
    }

    private static function text(mixed $value, int $length): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        return rtrim(mb_substr($text, 0, $length));
    }

    /**
     * A list, or a comma separated string as the admin row types it, to unique non-empty items.
     *
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $item) {
            $item = self::text($item, self::LIST_ITEM_LENGTH);
            if ($item !== '' && !in_array($item, $items, true)) {
                $items[] = $item;
            }
        }

        return array_slice($items, 0, self::MAX_LIST_ITEMS);
    }
}
