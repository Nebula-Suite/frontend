<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\StoreDetails;

use Magento\Directory\Model\RegionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;

/**
 * Store details from config, store view scope: Magento's `general/store_information/*` and
 * `trans_email/ident_general/email`, plus `siteation_storeinfo/opening_hours/*` and
 * `siteation_storeinfo/socials/*` when Siteation StoreInfo has written them. Only the config paths are
 * read, so this needs no StoreInfo code and prints the same values StoreInfo's view models give.
 */
class ConfigStoreDetails implements StoreDetailsInterface
{
    private const DAY_PATTERN = '/^(Mo|Tu|We|Th|Fr|Sa|Su)(-(Mo|Tu|We|Th|Fr|Sa|Su))?(,(Mo|Tu|We|Th|Fr|Sa|Su))* \\d{1,2}:\\d{2}-\\d{1,2}:\\d{2}$/';

    /** Social network => URL prefix for a bare handle, in StoreInfo's order. */
    public const SOCIALS = [
        'linkedin' => 'https://linkedin.com/company/',
        'facebook' => 'https://facebook.com/',
        'instagram' => 'https://instagram.com/',
        'threads' => 'https://threads.net/',
        'bluesky' => 'https://bsky.app/profile/',
        'mastodon' => 'https://mastodon.social/',
        'twitter' => 'https://twitter.com/',
        'pinterest' => 'https://pinterest.com/',
        'youtube' => 'https://youtube.com/',
        'vimeo' => 'https://vimeo.com/',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly RegionFactory $regionFactory
    ) {
    }

    public function getName(): string
    {
        return $this->info('name');
    }

    public function getTelephone(): string
    {
        return $this->info('phone');
    }

    public function getEmail(): string
    {
        return $this->value('trans_email/ident_general/email');
    }

    public function getAddress(): array
    {
        return array_filter([
            'streetAddress' => trim($this->info('street_line1') . ' ' . $this->info('street_line2')),
            'addressLocality' => $this->info('city'),
            'addressRegion' => $this->region(),
            'postalCode' => $this->info('postcode'),
            'addressCountry' => $this->info('country_id'),
        ]);
    }

    /**
     * From the per-day table when it is on (StoreInfo writes "08:00 - 17:00", an empty day takes the
     * hours line), else from the free text hours line, but only when that line already starts with a
     * day code: "08:00 - 17:00" alone is not valid and is left out.
     */
    public function getOpeningHours(): array
    {
        $line = $this->info('hours');
        if (!$this->scopeConfig->isSetFlag('siteation_storeinfo/opening_hours/enabled', ScopeInterface::SCOPE_STORE)) {
            $line = self::normaliseRange($line);

            return preg_match(self::DAY_PATTERN, $line) === 1 ? [$line] : [];
        }

        $hours = [];
        foreach ($this->dailyHours() as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $day = trim((string) ($entry['day'] ?? ''));
            $time = trim((string) ($entry['hours'] ?? ''));
            $time = self::normaliseRange($time === '' ? $line : $time);
            if ($day !== '' && preg_match('/^\d{1,2}:\d{2}-\d{1,2}:\d{2}$/', $time) === 1) {
                $hours[] = $day . ' ' . $time;
            }
        }

        return $hours;
    }

    public function getSocialLinks(): array
    {
        $links = [];
        foreach (self::SOCIALS as $network => $prefix) {
            $link = self::socialUrl($this->value('siteation_storeinfo/socials/' . $network), $prefix);
            if ($link !== '') {
                $links[] = $link;
            }
        }

        return $links;
    }

    /**
     * A full URL is kept, a bare handle gets the network's prefix and a trailing slash (as StoreInfo).
     */
    public static function socialUrl(string $value, string $prefix): string
    {
        if ($value === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_URL) === false ? $prefix . $value . '/' : $value;
    }

    private static function normaliseRange(string $value): string
    {
        return (string) preg_replace('/\s*-\s*/', '-', $value);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function dailyHours(): array
    {
        $value = $this->scopeConfig->getValue('siteation_storeinfo/opening_hours/daily_hours', ScopeInterface::SCOPE_STORE);
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private function region(): string
    {
        $id = $this->info('region_id');
        if (!is_numeric($id)) {
            return $id;
        }

        return trim((string) $this->regionFactory->create()->load((int) $id)->getName());
    }

    private function info(string $field): string
    {
        return $this->value('general/store_information/' . $field);
    }

    private function value(string $path): string
    {
        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));
    }
}
