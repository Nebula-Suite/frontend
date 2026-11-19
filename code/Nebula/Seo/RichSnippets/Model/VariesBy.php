<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

/**
 * The `product/varies_by` setting: which configurable attribute prints as which schema.org property in
 * a ProductGroup's `variesBy` and on its variants. Stored as `code=property` pairs, comma separated,
 * such as `color=color,dikte=size`.
 *
 * Google only reads the properties in PROPERTIES; a configurable attribute without a pair still varies
 * the variants, but prints as an `additionalProperty` instead.
 */
class VariesBy
{
    public const PROPERTIES = ['color', 'size', 'material', 'pattern', 'suggestedAge', 'suggestedGender'];

    /**
     * The posted value as stored: valid pairs only, first pair per attribute wins. Empty when none is valid.
     */
    public static function clean(string $value): string
    {
        $pairs = [];
        foreach (self::map($value) as $code => $property) {
            $pairs[] = $code . '=' . $property;
        }

        return implode(',', $pairs);
    }

    /**
     * @return array<string, string> attribute code => schema.org property
     */
    public static function map(string $value): array
    {
        $map = [];
        foreach (preg_split('/[,;\r\n]+/', $value) ?: [] as $pair) {
            [$code, $property] = array_map('trim', explode('=', $pair, 2)) + [1 => ''];
            $code = strtolower($code);
            if (preg_match('/^[a-z][a-z0-9_]{0,59}$/', $code) !== 1 || isset($map[$code])) {
                continue;
            }
            $match = array_values(array_filter(
                self::PROPERTIES,
                static fn (string $known): bool => strcasecmp($known, $property) === 0
            ));
            if ($match !== []) {
                $map[$code] = $match[0];
            }
        }

        return $map;
    }
}
