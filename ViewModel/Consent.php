<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\KnownCookies;
use Nebula\CookieConsent\Model\Log\Payload;

/**
 * Feeds the consent JSON island. The island is read by the module's script, which keeps the
 * page free of inline script.
 */
class Consent implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly Escaper $escaper,
        private readonly UrlInterface $urlBuilder,
        private readonly Payload $payload,
        private readonly KnownCookies $knownCookies = new KnownCookies()
    ) {
    }

    /**
     * The website id and Magento's cookie lifetime let the script keep writing the core
     * `user_allowed_save_cookie` (merged per website id) the way Magento's own notice does.
     *
     * @return array{enabled: bool, privacyUrl: string, policyVersion: int, lifetimeDays: int,
     *     websiteId: int, coreCookieLifetime: int, logUrl: string, logKeys: list<string>,
     *     cookies: array<string, list<string>>, geoUrl: string, gpc: bool}
     */
    public function getConfig(): array
    {
        return [
            'enabled' => $this->config->isEnabled(),
            'privacyUrl' => $this->config->getPrivacyUrl(),
            'policyVersion' => $this->config->getPolicyVersion(),
            'lifetimeDays' => $this->config->getLifetimeDays(),
            'websiteId' => (int) $this->storeManager->getStore()->getWebsiteId(),
            'coreCookieLifetime' => $this->config->getCoreCookieLifetime(),
            // Where the script reports each saved choice for the consent log.
            'logUrl' => $this->urlBuilder->getUrl('nebula_consent/log/record'),
            // Optional body keys a registered audit field accepts; the script sends no others.
            'logKeys' => $this->payload->getAuditKeys(),
            // Names of the declared cookies per switchable category; the script removes them on decline.
            'cookies' => $this->getCookieNamesByCategory(),
            // Empty without consent regions: everyone is asked and the script never calls the endpoint.
            'geoUrl' => $this->config->getRegions() === [] ? '' : $this->urlBuilder->getUrl('nebula_consent/geo/scope'),
            'gpc' => $this->config->isGpcHonoured(),
        ];
    }

    public function getBannerLayout(): string
    {
        return $this->config->getBannerLayout();
    }

    public function getBannerPosition(): string
    {
        return $this->config->getBannerPosition();
    }

    public function getConfigJson(): string
    {
        return (string) json_encode($this->getConfig(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * The banner sentence with its policy link. A store view text overrides the translation; both
     * may place the anchor with `%1` (URL) and `%2` (class). Only that one tag survives escaping.
     * With no privacy URL configured the anchor is dropped and its text stays.
     */
    public function getNoticeHtml(): string
    {
        $url = $this->config->getPrivacyUrl();
        $class = 'nebula-cookie-consent-link';
        $custom = $this->config->getText('notice');
        if ($custom !== '') {
            $text = str_replace(['%1', '%2'], [$this->escaper->escapeUrl($url), $class], $custom);
        } else {
            $text = (string) __(
                'We use our own cookies as well as third-party cookies on our websites to enhance your '
                . 'experience, analyze our traffic, and for security and marketing. Select "Accept All" to '
                . 'allow them to be used. Read our <a href="%1" class="%2">Cookie Policy</a>.',
                $url,
                $class
            );
        }
        if ($url === '') {
            $text = (string) preg_replace('#<a\b[^>]*>(.*?)</a>#s', '$1', $text);
        }

        return $this->escaper->escapeHtml($text, ['a']);
    }

    /** Plain text above the category switches in the preferences dialog. */
    public function getDialogIntro(): string
    {
        $custom = $this->config->getText('dialog_intro');

        return $custom !== '' ? $custom : (string) __(
            'To use these Services, we need your consent. By clicking on “Accept all”, you declare your '
            . 'consent to the use of all Services. You can also declare your consent by individually '
            . 'clicking on the sliders for each category of cookies and save.'
        );
    }

    /**
     * Necessary is fixed on and never stored; the others are switchable.
     *
     * @return list<array{key: string, title: string, description: string}>
     */
    public function getCategories(): array
    {
        $defaults = [
            'necessary' => [
                __('Necessary cookies'),
                __('Necessary cookies help make a website usable by enabling basic functions like page navigation and access to secure areas of the website. The website cannot function properly without these cookies.'),
            ],
            'preferences' => [
                __('Preferences cookies'),
                __('Preference cookies enable a website to remember information that changes the way the website behaves or looks, like your preferred language or the region that you are in.'),
            ],
            'statistics' => [
                __('Statistic cookies'),
                __('Statistic cookies help website owners to understand how visitors interact with websites by collecting and reporting information anonymously.'),
            ],
            'marketing' => [
                __('Marketing cookies'),
                __('Marketing cookies are used to track visitors across websites. The intention is to display ads that are relevant and engaging for the individual user and thereby more valuable for publishers and third party advertisers.'),
            ],
        ];

        $categories = [];
        foreach ($defaults as $key => [$title, $description]) {
            $categories[] = [
                'key' => $key,
                'title' => $this->config->getText($key . '_title') ?: (string) $title,
                'description' => $this->config->getText($key . '_description') ?: (string) $description,
            ];
        }

        return $categories;
    }

    /**
     * Cookies the merchant declared, each under one of the category keys. A merchant who declared
     * none gets the shipped list of known cookies.
     *
     * @return list<array{category: string, name: string, provider: string, purpose: string, duration: string}>
     */
    public function getCookies(): array
    {
        return $this->config->getCookieList() ?: $this->knownCookies->getAll();
    }

    /**
     * Cookie names per switchable category, from the effective list (declared, else shipped).
     * Rows without a switchable category are left out: necessary cookies are never removed. A
     * `<placeholder>` in a name becomes a `*` wildcard (`_ga_<container id>` removes `_ga_*`).
     *
     * @return array<string, list<string>>
     */
    private function getCookieNamesByCategory(): array
    {
        $names = ['preferences' => [], 'statistics' => [], 'marketing' => []];
        foreach ($this->getCookies() as $row) {
            if (isset($names[$row['category']])) {
                $names[$row['category']][] = (string) preg_replace('/<[^>]*>/', '*', $row['name']);
            }
        }

        return $names;
    }
}
