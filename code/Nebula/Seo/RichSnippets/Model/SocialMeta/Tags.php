<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\SocialMeta;

/**
 * Which Open Graph and Twitter card tags a page still needs. A tag another module already set (the
 * shop's own product OpenGraph, a landing page) is never overwritten; the twitter:* tags mirror the
 * og:* values the page ends up with, whoever set them.
 */
class Tags
{
    public const DESCRIPTION_LENGTH = 200;

    /** The og:* keys a page default may carry, in print order. */
    private const OG_KEYS = [
        'og:type', 'og:title', 'og:description', 'og:image', 'og:url', 'og:site_name', 'og:locale',
        'product:price:amount', 'product:price:currency',
    ];

    /** twitter:* key => the og:* key it mirrors. */
    private const MIRRORED = [
        'twitter:title' => 'og:title',
        'twitter:description' => 'og:description',
        'twitter:image' => 'og:image',
    ];

    /**
     * @param array<string, mixed> $existing the page metadata as set so far
     * @param array<string, string> $defaults og:* values for this page (see PageDefaults)
     * @param string $twitterSite the store's X/Twitter handle with its @, or empty
     * @param string $twitterCreator the content author's X/Twitter handle with its @, or empty
     * @return array<string, string> only the tags to add
     */
    public static function missing(
        array $existing,
        array $defaults,
        string $twitterSite = '',
        string $twitterCreator = ''
    ): array {
        $add = [];
        foreach (self::OG_KEYS as $key) {
            $value = trim((string) ($defaults[$key] ?? ''));
            if ($value !== '' && self::isEmpty($existing, $key)) {
                $add[$key] = $value;
            }
        }

        $final = $add + $existing;
        if (self::isEmpty($existing, 'twitter:card')) {
            $add['twitter:card'] = self::isEmpty($final, 'og:image') ? 'summary' : 'summary_large_image';
        }
        foreach (self::MIRRORED as $twitter => $og) {
            if (self::isEmpty($existing, $twitter) && !self::isEmpty($final, $og)) {
                $add[$twitter] = (string) $final[$og];
            }
        }
        if ($twitterSite !== '' && self::isEmpty($existing, 'twitter:site')) {
            $add['twitter:site'] = $twitterSite;
        }
        if ($twitterCreator !== '' && self::isEmpty($existing, 'twitter:creator')) {
            $add['twitter:creator'] = $twitterCreator;
        }

        return $add;
    }

    /**
     * Magento prints only keys starting with "og:" as <meta property>; the rest become <meta name>.
     * Facebook reads product:price:* from `property`, so those tags are rewritten in the rendered head.
     */
    public static function priceTagsAsProperty(string $html): string
    {
        return (string) preg_replace('/<meta name="(product:price:[a-z]+)"/', '<meta property="$1"', $html);
    }

    /**
     * HTML as one line of plain text, cut on a word boundary. Entities stay: Magento escapes metadata
     * without double encoding, so `&amp;` prints as it is.
     */
    public static function plain(string $html, int $length = self::DESCRIPTION_LENGTH): string
    {
        $text = str_replace('&nbsp;', ' ', strip_tags(str_replace('<', ' <', $html)));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:') . '…';
    }

    /**
     * The first candidate that is not empty as plain text (see plain()), or empty. Candidates go from
     * most to least specific, such as the entity's meta title before its name.
     */
    public static function first(int $length, mixed ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            $text = is_scalar($candidate) ? self::plain((string) $candidate, $length) : '';
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * An X/Twitter handle as `@name`, from `name`, `@name` or a profile URL; empty for anything else.
     */
    public static function handle(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^@?([A-Za-z0-9_]{1,15})$/', $value, $match) === 1) {
            return '@' . $match[1];
        }

        return self::twitterHandle([$value]);
    }

    /**
     * The X/Twitter handle (`@name`) from the store's social links, or empty.
     *
     * @param list<string> $links
     */
    public static function twitterHandle(array $links): string
    {
        foreach ($links as $link) {
            if (preg_match('#^https?://(?:www\.)?(?:twitter|x)\.com/@?([A-Za-z0-9_]{1,15})/?$#', trim($link), $match)) {
                return '@' . $match[1];
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private static function isEmpty(array $metadata, string $key): bool
    {
        return trim((string) ($metadata[$key] ?? '')) === '';
    }
}
