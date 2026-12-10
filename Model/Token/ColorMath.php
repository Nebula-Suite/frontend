<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model\Token;

/**
 * Colour helpers shared by the token pipeline and `ThemeConfig`.
 */
final class ColorMath
{
    private const COLOR_FUNCTIONS = 'rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix';

    /**
     * The CSS named colours plus transparent and currentcolor, lower case.
     *
     * @var string[]
     */
    private const KEYWORDS = [
        'aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure', 'beige', 'bisque', 'black', 'blanchedalmond',
        'blue', 'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse', 'chocolate', 'coral',
        'cornflowerblue', 'cornsilk', 'crimson', 'cyan', 'darkblue', 'darkcyan', 'darkgoldenrod', 'darkgray',
        'darkgreen', 'darkgrey', 'darkkhaki', 'darkmagenta', 'darkolivegreen', 'darkorange', 'darkorchid',
        'darkred', 'darksalmon', 'darkseagreen', 'darkslateblue', 'darkslategray', 'darkslategrey', 'darkturquoise',
        'darkviolet', 'deeppink', 'deepskyblue', 'dimgray', 'dimgrey', 'dodgerblue', 'firebrick', 'floralwhite',
        'forestgreen', 'fuchsia', 'gainsboro', 'ghostwhite', 'gold', 'goldenrod', 'gray', 'green', 'greenyellow',
        'grey', 'honeydew', 'hotpink', 'indianred', 'indigo', 'ivory', 'khaki', 'lavender', 'lavenderblush',
        'lawngreen', 'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan', 'lightgoldenrodyellow', 'lightgray',
        'lightgreen', 'lightgrey', 'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue', 'lightslategray',
        'lightslategrey', 'lightsteelblue', 'lightyellow', 'lime', 'limegreen', 'linen', 'magenta', 'maroon',
        'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple', 'mediumseagreen', 'mediumslateblue',
        'mediumspringgreen', 'mediumturquoise', 'mediumvioletred', 'midnightblue', 'mintcream', 'mistyrose',
        'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive', 'olivedrab', 'orange', 'orangered', 'orchid',
        'palegoldenrod', 'palegreen', 'paleturquoise', 'palevioletred', 'papayawhip', 'peachpuff', 'peru', 'pink',
        'plum', 'powderblue', 'purple', 'rebeccapurple', 'red', 'rosybrown', 'royalblue', 'saddlebrown', 'salmon',
        'sandybrown', 'seagreen', 'seashell', 'sienna', 'silver', 'skyblue', 'slateblue', 'slategray', 'slategrey',
        'snow', 'springgreen', 'steelblue', 'tan', 'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat',
        'white', 'whitesmoke', 'yellow', 'yellowgreen', 'transparent', 'currentcolor',
    ];

    /**
     * Normalise a configured colour, or return '' so the declaration is skipped.
     *
     * WHY THIS IS NOT JUST SANITISING. `ValueSanitizer::sanitize()` answers "can this
     * break out of the style attribute". It does not answer "is this a colour", and
     * for a token the second question is the one that matters, because an INVALID
     * value is strictly worse than no value at all.
     *
     * Found on 2026-08-14 on a live store whose three brand colours were stored as
     * `0C640D`, `527BCB`, `ED9702` — hex with the `#` left off, which is exactly what
     * a merchant types into a free-text field labelled "Primary Brand Color". Every
     * one passed the sanitiser unchanged and was emitted verbatim.
     *
     * The damage was not one wrong colour. `--color-primary` went invalid, so
     * `bg-primary` computed to transparent; `contrast()` could not parse it
     * either, so it fell back to white; and the storefront's `--color-primary-hover`
     * and `--color-accent` are both derived FROM that token via `color-mix()` and
     * `oklch(from ...)`, so they died with it. The visible result was white text on a
     * transparent background: every primary button on the site, including Sign In on
     * the login page, was invisible while remaining clickable.
     *
     * So a bare hex is repaired — it is unambiguous and it is the common mistake —
     * and anything still not recognisable as a colour is dropped rather than emitted,
     * which leaves the skin's own token in place and the button visible. Failing back
     * to the default is a wrong colour; failing forward with an invalid one is an
     * invisible interface.
     *
     * @param string $value
     * @param list<string> $knownTokens token names a `var()` may point at
     * @return string
     */
    public static function usable(string $value, array $knownTokens = []): string
    {
        if ($value === '') {
            return '';
        }

        // A bare hex: 3, 4, 6 or 8 digits, as every colour picker and every merchant
        // writes it when the field does not insist on the hash.
        if (preg_match('/^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return '#' . $value;
        }

        $lightDark = self::lightDarkParts($value);
        if ($lightDark !== null) {
            return self::isColor($lightDark['light'], $knownTokens) && self::isColor($lightDark['dark'], $knownTokens)
                ? $value
                : '';
        }

        return self::isColor($value, $knownTokens) ? $value : '';
    }

    /**
     * Whether a value is a single CSS colour. A `var()` counts only when it names a known token:
     * whether any other custom property exists, and holds a colour, is only known in the browser,
     * so a typo like `var(--nope)` would otherwise be saved and emitted as an invalid token.
     *
     * @param string $value
     * @param list<string> $knownTokens
     * @return bool
     */
    private static function isColor(string $value, array $knownTokens): bool
    {
        if (preg_match('/^var\(\s*--([a-z0-9-]+)\s*\)$/i', $value, $match)) {
            return in_array(strtolower($match[1]), $knownTokens, true);
        }

        return preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)
            || preg_match('/^(?:' . self::COLOR_FUNCTIONS . ')\(.*\)$/i', $value)
            || in_array(strtolower($value), self::KEYWORDS, true);
    }

    /**
     * Readable text colour for text on the given colour: whichever of #ffffff and #111111 has the
     * higher WCAG contrast ratio. A `light-dark()` pair gets a pair. Falls back to white for colours
     * we cannot parse here (e.g. oklch()).
     *
     * @param string $color
     * @return string
     */
    public static function contrast(string $color): string
    {
        $parts = self::lightDarkParts($color);
        if ($parts !== null) {
            $light = self::contrast($parts['light']);
            $dark = self::contrast($parts['dark']);

            return $light === $dark ? $light : "light-dark({$light}, {$dark})";
        }

        $luminance = self::luminance($color);
        if ($luminance === null) {
            return '#ffffff';
        }

        $onWhite = 1.05 / ($luminance + 0.05);
        $onDark = ($luminance + 0.05) / ((float) self::luminance('#111111') + 0.05);

        return $onDark > $onWhite ? '#111111' : '#ffffff';
    }

    /**
     * The two halves of a top-level `light-dark(light, dark)` expression.
     *
     * @param string $value
     * @return array{light: string, dark: string}|null null when the value is not one
     */
    public static function lightDarkParts(string $value): ?array
    {
        $value = trim($value);
        if (!str_starts_with($value, 'light-dark(') || !str_ends_with($value, ')')) {
            return null;
        }

        $inner = substr($value, strlen('light-dark('), -1);
        $depth = 0;
        $commas = [];
        foreach (str_split($inner) as $i => $char) {
            $depth += match ($char) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth < 0) {
                return null;
            }
            if ($char === ',' && $depth === 0) {
                $commas[] = $i;
            }
        }
        if ($depth !== 0 || count($commas) !== 1) {
            return null;
        }

        $light = trim(substr($inner, 0, $commas[0]));
        $dark = trim(substr($inner, $commas[0] + 1));

        return $light === '' || $dark === '' ? null : ['light' => $light, 'dark' => $dark];
    }

    /**
     * Wrap a configured colour in `light-dark()`. A single colour is always the light mode value,
     * however dark it is; the dark mode value stays the default. A `light-dark()` value is untouched.
     *
     * @param string $color
     * @param string $defaultDark
     * @return string
     */
    public static function wrapLightDark(string $color, string $defaultDark): string
    {
        return str_starts_with($color, 'light-dark(') ? $color : "light-dark({$color}, {$defaultDark})";
    }

    /**
     * WCAG relative luminance of a hex colour, or null when it is not a hex colour.
     *
     * @param string $color
     * @return float|null
     */
    public static function luminance(string $color): ?float
    {
        $rgb = self::hexToRgb($color);
        if ($rgb === null) {
            return null;
        }
        $channels = array_map(static function (int $value): float {
            $channel = $value / 255;
            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * WCAG 2 contrast ratio between two hex colours, from 1 to 21, or null when either is not a
     * hex colour. The one WCAG implementation: campaign saves and the skin contrast gate call it.
     *
     * @param string $foreground
     * @param string $background
     * @return float|null
     */
    public static function contrastRatio(string $foreground, string $background): ?float
    {
        $a = self::luminance($foreground);
        $b = self::luminance($background);
        if ($a === null || $b === null) {
            return null;
        }

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * A dark mode version of a brand colour: same hue and chroma, lightness raised in oklch until
     * the colour reaches the ratio against every given dark background. A colour that already
     * passes is returned unchanged.
     *
     * @param string $color
     * @param list<string> $backgrounds hex dark backgrounds the colour is painted on
     * @param float $minRatio
     * @return string|null null when the colour is not a hex colour or no lightness reaches the ratio
     */
    public static function deriveDark(string $color, array $backgrounds, float $minRatio = 3.0): ?string
    {
        $rgb = self::hexToRgb($color);
        if ($rgb === null || $backgrounds === []) {
            return null;
        }

        $passes = static function (string $candidate) use ($backgrounds, $minRatio): bool {
            foreach ($backgrounds as $background) {
                $ratio = self::contrastRatio($candidate, $background);
                if ($ratio === null || $ratio < $minRatio) {
                    return false;
                }
            }

            return true;
        };
        $hex = self::rgbToHex($rgb);
        if ($passes($hex)) {
            return $hex;
        }

        [$lightness, $chroma, $hue] = self::rgbToOklch($rgb);
        for ($step = 1; $step <= 60; $step++) {
            $candidate = self::oklchToHex(min(1.0, $lightness + $step * 0.01), $chroma, $hue);
            if ($passes($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     * @return string
     */
    private static function rgbToHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     * @return array{0:float,1:float,2:float} lightness 0 to 1, chroma, hue in degrees
     */
    private static function rgbToOklch(array $rgb): array
    {
        [$r, $g, $b] = array_map(static function (int $value): float {
            $channel = $value / 255;
            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $lab = [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];

        return [$lab[0], hypot($lab[1], $lab[2]), fmod(rad2deg(atan2($lab[2], $lab[1])) + 360, 360)];
    }

    /**
     * An oklch colour as hex. Out of gamut colours lose chroma, never lightness or hue.
     *
     * @param float $lightness
     * @param float $chroma
     * @param float $hue degrees
     * @return string
     */
    private static function oklchToHex(float $lightness, float $chroma, float $hue): string
    {
        for ($try = 0; $try < 40; $try++) {
            $a = $chroma * cos(deg2rad($hue));
            $b = $chroma * sin(deg2rad($hue));
            $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
            $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
            $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
            $linear = [
                4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
                -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
                -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
            ];
            if (min($linear) >= -0.0005 && max($linear) <= 1.0005) {
                break;
            }
            $chroma *= 0.95;
        }

        return self::rgbToHex(array_map(static function (float $value): int {
            $value = max(0.0, min(1.0, $value));
            $encoded = $value <= 0.0031308 ? 12.92 * $value : 1.055 * $value ** (1 / 2.4) - 0.055;
            return (int) round($encoded * 255);
        }, $linear));
    }

    /**
     * @return array{0:int,1:int,2:int}|null
     */
    public static function hexToRgb(string $color): ?array
    {
        $hex = ltrim($color, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            return null;
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
