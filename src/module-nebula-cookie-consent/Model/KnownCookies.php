<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

/**
 * The cookies the module and the usual Magento and tracking integrations set, with provider,
 * lifetime and purpose. Draft texts: they fall under the legal review before the repository
 * goes public (owner decision 9).
 *
 * Rows have the shape of {@see Config::getCookieList()}, so a merchant's own list and this one
 * render the same way. Names ending in an angle bracket placeholder stand for a per-site id.
 */
class KnownCookies
{
    private const NECESSARY = 'necessary';
    private const STATISTICS = 'statistics';
    private const MARKETING = 'marketing';

    private const MAGENTO = 'Magento';
    private const NEBULA = 'Nebula Cookie Consent';
    private const GA4 = 'Google Analytics';
    private const ADS = 'Google Ads';
    private const META = 'Meta';
    private const UET = 'Microsoft Advertising';
    private const CLARITY = 'Microsoft Clarity';
    private const HOTJAR = 'Hotjar';

    /**
     * Every shipped cookie as [category, name, provider, purpose, duration]. Purpose and duration
     * are listed literally so the translation extraction finds them.
     *
     * @return list<array{category: string, name: string, provider: string, purpose: string, duration: string}>
     */
    public function getAll(): array
    {
        $rows = [
            [self::NECESSARY, 'PHPSESSID', self::MAGENTO, __('Keeps your visit and shopping session together.'), __('Session')],
            [self::NECESSARY, 'form_key', self::MAGENTO, __('Protects forms against cross-site request forgery.'), __('Session')],
            [self::NECESSARY, 'X-Magento-Vary', self::MAGENTO, __('Tells the shop whether to show a cached or a personalised page.'), __('Session')],
            [self::NECESSARY, 'private_content_version', self::MAGENTO, __('Tells the browser when stored cart and account data must be refreshed.'), __('10 years')],
            [self::NECESSARY, 'mage-messages', self::MAGENTO, __('Shows messages such as an item added to your cart.'), __('1 year')],
            [self::NECESSARY, 'user_allowed_save_cookie', self::MAGENTO, __('Remembers that you answered the cookie notice.'), __('1 year')],
            [self::NECESSARY, 'nebula_consent', self::NEBULA, __('Remembers your cookie choices.'), __('180 days')],
            [self::STATISTICS, '_ga', self::GA4, __('Tells visitors apart to measure how the shop is used.'), __('2 years')],
            [self::STATISTICS, '_ga_<container id>', self::GA4, __('Keeps the state of one visit for Google Analytics.'), __('2 years')],
            [self::MARKETING, '_gcl_au', self::ADS, __('Measures how well Google Ads lead to purchases.'), __('90 days')],
            [self::MARKETING, '_gcl_aw', self::ADS, __('Stores the Google Ads click that led to your visit.'), __('90 days')],
            [self::MARKETING, 'IDE', self::ADS, __('Shows relevant ads and measures their reach across websites.'), __('13 months')],
            [self::MARKETING, '_fbp', self::META, __('Lets Meta recognise a browser to measure and target ads.'), __('90 days')],
            [self::MARKETING, '_fbc', self::META, __('Stores the Meta ad click that led to your visit.'), __('90 days')],
            [self::MARKETING, '_uetsid', self::UET, __('Tracks one visit for Microsoft Advertising.'), __('1 day')],
            [self::MARKETING, '_uetvid', self::UET, __('Recognises a returning visitor for Microsoft Advertising.'), __('13 months')],
            [self::STATISTICS, '_clck', self::CLARITY, __('Lets Microsoft Clarity recognise a returning visitor.'), __('1 year')],
            [self::STATISTICS, '_clsk', self::CLARITY, __('Groups the page views of one visit for Microsoft Clarity.'), __('1 day')],
            [self::STATISTICS, '_hjSessionUser_<site id>', self::HOTJAR, __('Recognises a returning visitor for Hotjar.'), __('1 year')],
            [self::STATISTICS, '_hjSession_<site id>', self::HOTJAR, __('Keeps the data of one visit for Hotjar.'), __('30 minutes')],
            [self::STATISTICS, '_hjFirstSeen', self::HOTJAR, __('Detects the first visit of a new user for Hotjar.'), __('30 minutes')],
        ];

        $list = [];
        foreach ($rows as [$category, $name, $provider, $purpose, $duration]) {
            $list[] = [
                'category' => $category,
                'name' => $name,
                'provider' => $provider,
                'purpose' => (string) $purpose,
                'duration' => (string) $duration,
            ];
        }

        return $list;
    }
}
