<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

/**
 * Option labels and values as plain text, so a template only has to escape.
 */
final class OptionText
{
    /**
     * One option as a label/value line. Core's print_value is the plain form of a value and is never
     * markup: a typed text option's is the raw text, so stripping tags from it would drop a value
     * such as "<b>". Only the formatted value, used when there is no print_value, is markup.
     *
     * @param array<string, mixed> $option a core option array (label, value, optional print_value)
     * @return array{label: string, value: string}
     */
    public static function line(array $option): array
    {
        $plain = array_key_exists('print_value', $option);
        $raw = $plain ? $option['print_value'] : ($option['value'] ?? '');
        $text = static fn ($v): string => $plain ? self::fromName((string) $v) : self::fromHtml((string) $v);
        $value = is_array($raw) ? implode(', ', array_map($text, $raw)) : $text($raw);

        return ['label' => self::fromHtml((string) ($option['label'] ?? '')), 'value' => $value];
    }

    /**
     * @param string $html a value Magento formatted as markup (a custom option value, a file link)
     * @return string plain text: tags removed, entities decoded, whitespace collapsed
     */
    public static function fromHtml(string $html): string
    {
        return self::fromName(strip_tags($html));
    }

    /**
     * @param string $name text that is not markup but may hold entities (&trade;, an escaped title)
     * @return string the name with entities decoded and whitespace collapsed
     */
    public static function fromName(string $name): string
    {
        $text = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
