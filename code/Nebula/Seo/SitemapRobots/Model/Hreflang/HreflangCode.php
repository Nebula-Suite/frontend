<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Hreflang;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Maps a store view to its hreflang code from its locale (general/locale/code): nl_NL -> nl-NL.
 *
 * Same rules as Nebula\CanonicalHreflang\Model\HreflangCode, kept as a copy because this module
 * must not depend on Nebula Pro. BCP 47 casing is by position: language lower, a four letter
 * script title case (zh_Hans_CN -> zh-Hans-CN), a region upper case.
 */
class HreflangCode
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function forStore(int $storeId): string
    {
        return $this->fromLocale((string) $this->scopeConfig->getValue(
            'general/locale/code',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function fromLocale(string $locale): string
    {
        $parts = preg_split('/[_-]/', trim($locale)) ?: [];

        // "_DE" is malformed, not German: an empty language subtag gives no code.
        $language = strtolower((string) ($parts[0] ?? ''));
        if ($language === '') {
            return '';
        }

        $subtags = [$language];
        foreach (array_slice($parts, 1) as $part) {
            if ($part === '') {
                continue;
            }
            $subtags[] = preg_match('/^[A-Za-z]{4}$/', $part) === 1
                ? ucfirst(strtolower($part))
                : strtoupper($part);
        }

        $code = implode('-', $subtags);

        return self::isValid($code) ? $code : '';
    }

    /**
     * Whether a code is a BCP47 language tag usable as hreflang (language, optional script,
     * region and variants; no extensions or private use).
     *
     * @param string $code
     * @return bool
     */
    public static function isValid(string $code): bool
    {
        return preg_match(
            '/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|[0-9]{3}))?(-([A-Za-z0-9]{5,8}|[0-9][A-Za-z0-9]{3}))*$/',
            $code
        ) === 1;
    }
}
