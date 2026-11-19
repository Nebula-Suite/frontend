<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The rules for one location (`nebula_richsnippets_location`), in the style of ContactPoints: validate()
 * is what the admin Save runs, and it refuses a location with any invalid value instead of dropping it;
 * read() applies the same rules to a stored row for the storefront, so a row written around the admin
 * (SQL, an import, an older version) cannot print an invalid value either.
 *
 * Opening hours are stored as JSON, `{"Mo": {"opens": "08:00", "closes": "17:00"}, ...}`: only open days,
 * 24 hour HH:MM, closing after opening on the same day. A day without both times is closed.
 */
class LocationData
{
    /** schema.org day names by the two letter key used in storage and in the form field names. */
    public const DAYS = [
        'Mo' => 'Monday',
        'Tu' => 'Tuesday',
        'We' => 'Wednesday',
        'Th' => 'Thursday',
        'Fr' => 'Friday',
        'Sa' => 'Saturday',
        'Su' => 'Sunday',
    ];

    /** LocalBusiness subtypes a location may be; empty means LocalBusiness itself. */
    public const BUSINESS_TYPES = ['HardwareStore', 'WholesaleStore', 'Store'];

    public const TIME_PATTERN = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';
    public const COUNTRY_PATTERN = '/^[A-Z]{2}$/';

    /** Free text fields and their length (the column length). */
    public const TEXT_LENGTHS = [
        'name' => 128,
        'street' => 255,
        'postcode' => 16,
        'city' => 128,
        'region' => 128,
    ];

    /** Without these a location is no LocalBusiness Google can use, so it is refused and never printed. */
    public const REQUIRED = ['name', 'street', 'city', 'country_id'];

    /**
     * Cleans a posted location for saving. Every key in the returned errors names a form field (or
     * `geo`, `hours_<day>`) whose value would otherwise be dropped; the caller must refuse the save
     * when there is any.
     *
     * @param array<string, mixed> $post the admin form's fields (hours as hours_<day>_opens/closes)
     * @return array{0: array<string, mixed>, 1: list<string>} the row to store, and the error keys
     */
    public static function validate(array $post): array
    {
        $errors = [];
        $row = [
            'is_active' => self::flag($post['is_active'] ?? 1),
            'sort_order' => self::integer($post['sort_order'] ?? 0),
            'store_ids' => self::storeIds($post['store_ids'] ?? []),
        ];
        foreach (self::TEXT_LENGTHS as $field => $length) {
            $row[$field] = self::text($post[$field] ?? '', $length);
        }

        $country = strtoupper(self::text($post['country_id'] ?? '', 10));
        $row['country_id'] = preg_match(self::COUNTRY_PATTERN, $country) === 1 ? $country : '';
        if ($row['country_id'] === '' && self::text($post['country_id'] ?? '', 10) !== '') {
            $errors[] = 'country_id';
        }
        foreach (self::REQUIRED as $field) {
            if ($row[$field] === '' && !in_array($field, $errors, true)) {
                $errors[] = $field;
            }
        }

        $type = self::text($post['business_type'] ?? '', 32);
        $row['business_type'] = self::businessType($type);
        if ($type !== '' && $type !== 'LocalBusiness' && $row['business_type'] === '') {
            $errors[] = 'business_type';
        }

        $telephone = self::text($post['telephone'] ?? '', 30);
        $row['telephone'] = self::telephone($telephone);
        if ($telephone !== '' && $row['telephone'] === '') {
            $errors[] = 'telephone';
        }
        $email = self::text($post['email'] ?? '', 254);
        $row['email'] = self::email($email);
        if ($email !== '' && $row['email'] === '') {
            $errors[] = 'email';
        }

        $row['latitude'] = self::coordinate($post['latitude'] ?? '', 90);
        $row['longitude'] = self::coordinate($post['longitude'] ?? '', 180);
        foreach (['latitude', 'longitude'] as $field) {
            if ($row[$field] === null && self::text($post[$field] ?? '', 32) !== '') {
                $errors[] = $field;
            }
        }
        if (($row['latitude'] === null) !== ($row['longitude'] === null)) {
            $errors[] = 'geo';
            $row['latitude'] = $row['longitude'] = null;
        }

        $hours = [];
        foreach (array_keys(self::DAYS) as $day) {
            $key = strtolower($day);
            $opens = self::text($post['hours_' . $key . '_opens'] ?? '', 5);
            $closes = self::text($post['hours_' . $key . '_closes'] ?? '', 5);
            if ($opens === '' && $closes === '') {
                continue;
            }
            $span = self::span($opens, $closes);
            if ($span === null) {
                $errors[] = 'hours_' . $key;
                continue;
            }
            $hours[$day] = $span;
        }
        $row['opening_hours'] = $hours === [] ? null : (string) json_encode($hours);

        return [$row, $errors];
    }

    /**
     * A stored row as the storefront uses it, or null when it lacks what a location needs. Invalid
     * optional values are left out (phone, e-mail, a day's hours, both coordinates).
     *
     * @param array<string, mixed> $row a `nebula_richsnippets_location` row
     * @return array{id: int, name: string, business_type: string, street: string, postcode: string, city: string, region: string, country_id: string, telephone: string, email: string, latitude: ?float, longitude: ?float, opening_hours: array<string, array{opens: string, closes: string}>}|null
     */
    public static function read(array $row): ?array
    {
        $location = ['id' => self::integer($row['location_id'] ?? 0)];
        foreach (self::TEXT_LENGTHS as $field => $length) {
            $location[$field] = self::text($row[$field] ?? '', $length);
        }
        $country = strtoupper(self::text($row['country_id'] ?? '', 10));
        $location['country_id'] = preg_match(self::COUNTRY_PATTERN, $country) === 1 ? $country : '';
        foreach (self::REQUIRED as $field) {
            if ($location[$field] === '') {
                return null;
            }
        }
        if ($location['id'] <= 0) {
            return null;
        }

        $latitude = self::coordinate($row['latitude'] ?? '', 90);
        $longitude = self::coordinate($row['longitude'] ?? '', 180);
        $geo = $latitude !== null && $longitude !== null;

        return [
            'id' => $location['id'],
            'name' => $location['name'],
            'business_type' => self::businessType(self::text($row['business_type'] ?? '', 32)),
            'street' => $location['street'],
            'postcode' => $location['postcode'],
            'city' => $location['city'],
            'region' => $location['region'],
            'country_id' => $location['country_id'],
            'telephone' => self::telephone(self::text($row['telephone'] ?? '', 30)),
            'email' => self::email(self::text($row['email'] ?? '', 254)),
            'latitude' => $geo ? $latitude : null,
            'longitude' => $geo ? $longitude : null,
            'opening_hours' => self::hours($row['opening_hours'] ?? null),
        ];
    }

    /**
     * The stored opening hours JSON, cleaned: valid open days in Mo..Su order.
     *
     * @return array<string, array{opens: string, closes: string}>
     */
    public static function hours(mixed $json): array
    {
        if (is_string($json)) {
            $json = trim($json) === '' ? [] : json_decode($json, true);
        }
        if (!is_array($json)) {
            return [];
        }

        $hours = [];
        foreach (array_keys(self::DAYS) as $day) {
            $span = $json[$day] ?? null;
            if (!is_array($span)) {
                continue;
            }
            $span = self::span(
                self::text($span['opens'] ?? '', 5),
                self::text($span['closes'] ?? '', 5)
            );
            if ($span !== null) {
                $hours[$day] = $span;
            }
        }

        return $hours;
    }

    /**
     * The stored opening hours as the admin form's per-day fields.
     *
     * @return array<string, string>
     */
    public static function hourFields(mixed $json): array
    {
        $hours = self::hours($json);
        $fields = [];
        foreach (array_keys(self::DAYS) as $day) {
            $key = 'hours_' . strtolower($day);
            $fields[$key . '_opens'] = $hours[$day]['opens'] ?? '';
            $fields[$key . '_closes'] = $hours[$day]['closes'] ?? '';
        }

        return $fields;
    }

    /**
     * @return array{opens: string, closes: string}|null
     */
    private static function span(string $opens, string $closes): ?array
    {
        if (preg_match(self::TIME_PATTERN, $opens) !== 1 || preg_match(self::TIME_PATTERN, $closes) !== 1) {
            return null;
        }

        // Same-day spans only: HH:MM strings compare in time order.
        return strcmp($closes, $opens) > 0 ? ['opens' => $opens, 'closes' => $closes] : null;
    }

    private static function businessType(string $type): string
    {
        return in_array($type, self::BUSINESS_TYPES, true) ? $type : '';
    }

    private static function telephone(string $telephone): string
    {
        return preg_match(ContactPoints::TELEPHONE_PATTERN, $telephone) === 1 ? $telephone : '';
    }

    private static function email(string $email): string
    {
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    /**
     * A coordinate within -$limit..$limit, rounded to the column's 7 decimals; null when empty or invalid.
     */
    private static function coordinate(mixed $value, int $limit): ?float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if ($value === null || $value === '' || is_bool($value) || !is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        if (!is_finite($number) || abs($number) > $limit) {
            return null;
        }

        return round($number, 7);
    }

    /**
     * Store view ids; 0 (all store views) wins over a list. Nothing chosen is all store views.
     *
     * @return list<int>
     */
    private static function storeIds(mixed $value): array
    {
        if (is_string($value) || is_int($value)) {
            $value = explode(',', (string) $value);
        }
        if (!is_array($value)) {
            return [0];
        }

        $ids = [];
        foreach ($value as $id) {
            if (is_scalar($id) && preg_match('/^\d+$/', trim((string) $id)) === 1) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids === [] || in_array(0, $ids, true) ? [0] : $ids;
    }

    private static function flag(mixed $value): int
    {
        return in_array($value, [true, 1, '1', 'true', 'on'], true) ? 1 : 0;
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value, int $length): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        return rtrim(mb_substr($text, 0, $length));
    }
}
