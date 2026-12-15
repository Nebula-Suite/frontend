<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\CookieConsent\Model\Config\Source\BannerLayout;
use Nebula\CookieConsent\Model\Config\Source\BannerPosition;

/**
 * Store-scoped settings of the consent banner. Off by default: installing the package changes
 * nothing until a merchant turns it on.
 */
class Config
{
    public const XML_PATH_ENABLED = 'nebula_cookie_consent/general/enabled';
    public const XML_PATH_PRIVACY_URL = 'nebula_cookie_consent/general/privacy_url';
    public const XML_PATH_POLICY_VERSION = 'nebula_cookie_consent/general/policy_version';
    public const XML_PATH_LIFETIME = 'nebula_cookie_consent/general/lifetime';
    public const XML_PATH_BANNER_LAYOUT = 'nebula_cookie_consent/banner/layout';
    public const XML_PATH_BANNER_POSITION = 'nebula_cookie_consent/banner/position';
    public const XML_PATH_REGIONS = 'nebula_cookie_consent/consent_mode/regions';
    public const XML_PATH_COUNTRY_HEADER = 'nebula_cookie_consent/consent_mode/country_header';
    public const XML_PATH_REGION_HEADER = 'nebula_cookie_consent/consent_mode/region_header';
    public const XML_PATH_GPC = 'nebula_cookie_consent/consent_mode/gpc';
    public const XML_PATH_LOG_RETENTION = 'nebula_cookie_consent/log/retention_days';
    /** Magento's own `user_allowed_save_cookie` lifetime, the value Magento\Cookie\Helper\Cookie reads. */
    public const XML_PATH_CORE_COOKIE_LIFETIME = 'web/cookie/cookie_restriction_lifetime';
    private const CORE_COOKIE_LIFETIME_DEFAULT = 31536000;
    private const XML_PATH_TEXTS = 'nebula_cookie_consent/texts/';
    public const XML_PATH_COOKIE_LIST = 'nebula_cookie_consent/cookies/list';
    /** Names a merchant can write in the region list, expanded to ISO 3166 codes. */
    public const REGION_GROUPS = [
        'EU' => ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'],
        'EEA' => ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO'],
        'UK' => ['GB'],
    ];
    private const COOKIE_FIELDS = ['category', 'name', 'provider', 'purpose', 'duration'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getPrivacyUrl(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_PRIVACY_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /** Starts at 1; a higher number than the visitor's stored one asks again. */
    public function getPolicyVersion(?int $storeId = null): int
    {
        return max(1, (int) $this->scopeConfig->getValue(
            self::XML_PATH_POLICY_VERSION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /** Days a stored choice stays valid. */
    public function getLifetimeDays(?int $storeId = null): int
    {
        return max(1, (int) $this->scopeConfig->getValue(
            self::XML_PATH_LIFETIME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /** One of the BannerLayout values; anything else falls back to the bar. */
    public function getBannerLayout(?int $storeId = null): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_BANNER_LAYOUT, ScopeInterface::SCOPE_STORE, $storeId);

        return in_array($value, [BannerLayout::BAR, BannerLayout::BOX, BannerLayout::CORNER], true)
            ? $value
            : BannerLayout::BAR;
    }

    /** One of the BannerPosition values; anything else falls back to the bottom edge. */
    public function getBannerPosition(?int $storeId = null): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_BANNER_POSITION, ScopeInterface::SCOPE_STORE, $storeId);
        $known = [
            BannerPosition::BOTTOM, BannerPosition::TOP, BannerPosition::BOTTOM_START,
            BannerPosition::BOTTOM_END, BannerPosition::TOP_START, BannerPosition::TOP_END,
        ];

        return in_array($value, $known, true) ? $value : BannerPosition::BOTTOM;
    }

    /** Days the consent log keeps a row. Global: one cron cleans every store's rows. */
    public function getLogRetentionDays(): int
    {
        return max(1, (int) $this->scopeConfig->getValue(self::XML_PATH_LOG_RETENTION));
    }

    /** Seconds Magento keeps its `user_allowed_save_cookie`; the consent script writes it too. */
    public function getCoreCookieLifetime(?int $storeId = null): int
    {
        $value = (int) $this->scopeConfig->getValue(
            self::XML_PATH_CORE_COOKIE_LIFETIME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $value > 0 ? $value : self::CORE_COOKIE_LIFETIME_DEFAULT;
    }

    /**
     * A merchant-written text for this store view, or '' when none is set and the translated
     * default applies. Keys: `notice`, `dialog_intro`, `<category>_title`, `<category>_description`.
     */
    public function getText(string $key, ?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_TEXTS . $key,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * The cookie list as stored: a JSON array of rows with category, name, provider, purpose
     * and duration. Malformed JSON and rows without a name are dropped, never thrown.
     *
     * @return list<array{category: string, name: string, provider: string, purpose: string, duration: string}>
     */
    public function getCookieList(?int $storeId = null): array
    {
        $raw = trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_COOKIE_LIST,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        $rows = $raw === '' ? null : json_decode($raw, true);
        if (!is_array($rows)) {
            return [];
        }

        $list = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach (self::COOKIE_FIELDS as $field) {
                $clean[$field] = is_scalar($row[$field] ?? null) ? trim((string) $row[$field]) : '';
            }
            if ($clean['name'] !== '') {
                $list[] = $clean;
            }
        }

        return $list;
    }

    /**
     * ISO 3166 country or subdivision codes (`DE`, `US-CA`) consent is asked in: the denied Consent
     * Mode default and the banner. `EU`, `EEA` and `UK` expand to their country codes. Empty means
     * everywhere. Anything that is not a code is dropped.
     *
     * @return string[]
     */
    public function getRegions(?int $storeId = null): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_PATH_REGIONS, ScopeInterface::SCOPE_STORE, $storeId);
        $codes = [];
        foreach (preg_split('/[\s,;]+/', strtoupper($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $code) {
            foreach (self::REGION_GROUPS[$code] ?? [$code] as $member) {
                if (preg_match('/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', $member) === 1) {
                    $codes[$member] = $member;
                }
            }
        }

        return array_values($codes);
    }

    /** Request header the CDN puts the visitor's ISO country in (Cloudflare: `CF-IPCountry`). */
    public function getCountryHeader(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_COUNTRY_HEADER, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /** Request header with the subdivision code, for US states (Cloudflare: `CF-Region-Code`). */
    public function getRegionHeader(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_REGION_HEADER, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /** Whether a Global Privacy Control signal in the browser denies marketing. */
    public function isGpcHonoured(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_GPC, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
