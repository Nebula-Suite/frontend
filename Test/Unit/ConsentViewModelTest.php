<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\KnownCookies;
use Nebula\CookieConsent\Model\Log\Payload;
use Nebula\CookieConsent\ViewModel\Consent;
use PHPUnit\Framework\TestCase;

class ConsentViewModelTest extends TestCase
{
    /**
     * @param array<string, string|null> $values
     */
    private function viewModel(array $values, bool $enabled = false, int|string $websiteId = 1): Consent
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $values[$path] ?? null
        );

        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn($websiteId);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        // The core escaper reaches for the ObjectManager when it keeps tags; its output is the
        // framework's to test. The stub passes the text through, so these tests see the markup logic.
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route) => 'https://shop.test/' . $route . '/'
        );

        return new Consent(new Config($scopeConfig), $storeManager, $escaper, $urlBuilder, new Payload(), new KnownCookies());
    }

    public function testReadsStoredSettings(): void
    {
        $vm = $this->viewModel([
            Config::XML_PATH_PRIVACY_URL => ' /privacy ',
            Config::XML_PATH_POLICY_VERSION => '3',
            Config::XML_PATH_LIFETIME => '90',
            Config::XML_PATH_CORE_COOKIE_LIFETIME => '3600',
            Config::XML_PATH_COOKIE_LIST => (string) json_encode([['category' => 'necessary', 'name' => 'PHPSESSID']]),
        ], true, '2');

        self::assertSame(
            [
                'enabled' => true,
                'privacyUrl' => '/privacy',
                'policyVersion' => 3,
                'lifetimeDays' => 90,
                'websiteId' => 2,
                'coreCookieLifetime' => 3600,
                'logUrl' => 'https://shop.test/nebula_consent/log/record/',
                'logKeys' => [],
                'cookies' => ['preferences' => [], 'statistics' => [], 'marketing' => []],
                'geoUrl' => '',
                'gpc' => true,
            ],
            $vm->getConfig()
        );
    }

    public function testGeoUrlAppearsOnlyWithConsentRegions(): void
    {
        $with = $this->viewModel([Config::XML_PATH_REGIONS => 'EEA, CH'])->getConfig();
        self::assertSame('https://shop.test/nebula_consent/geo/scope/', $with['geoUrl']);
        self::assertSame('', $this->viewModel([])->getConfig()['geoUrl']);
    }

    public function testUnsetValuesFallBackToSafeFloors(): void
    {
        $config = $this->viewModel([])->getConfig();

        self::assertFalse($config['enabled']);
        self::assertSame('', $config['privacyUrl']);
        self::assertSame(1, $config['policyVersion']);
        self::assertSame(1, $config['lifetimeDays']);
        self::assertSame(31536000, $config['coreCookieLifetime']);
    }

    public function testJsonIsDecodableAndCarriesTheSameConfig(): void
    {
        $vm = $this->viewModel([Config::XML_PATH_PRIVACY_URL => '/privacy']);

        self::assertSame($vm->getConfig(), json_decode($vm->getConfigJson(), true));
    }

    public function testJsonCannotEndTheScriptBlockItSitsIn(): void
    {
        $vm = $this->viewModel([Config::XML_PATH_PRIVACY_URL => '/p?a=1&b=</script><b>']);
        $json = $vm->getConfigJson();

        self::assertStringNotContainsString('</', $json);
        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertSame($vm->getConfig(), json_decode($json, true));
    }

    public function testNoticeKeepsTheCookiePolicyLink(): void
    {
        $html = $this->viewModel([Config::XML_PATH_PRIVACY_URL => '/privacy'])->getNoticeHtml();

        self::assertStringContainsString('<a href="/privacy"', $html);
        self::assertStringContainsString('nebula-cookie-consent-link', $html);
    }

    public function testNoticeDropsTheAnchorWithoutAPrivacyUrl(): void
    {
        $html = $this->viewModel([])->getNoticeHtml();

        self::assertStringNotContainsString('<a', $html);
        self::assertStringContainsString('Cookie Policy', $html);
    }

    public function testStoreViewNoticeReplacesTheTranslationAndPlacesTheLink(): void
    {
        $vm = $this->viewModel([
            Config::XML_PATH_PRIVACY_URL => '/privacy',
            'nebula_cookie_consent/texts/notice' => 'Hi. <a href="%1" class="%2">Policy</a>',
        ]);

        self::assertSame(
            'Hi. <a href="/privacy" class="nebula-cookie-consent-link">Policy</a>',
            $vm->getNoticeHtml()
        );
    }

    public function testStoreViewNoticeDropsTheAnchorWithoutAPrivacyUrl(): void
    {
        $vm = $this->viewModel(['nebula_cookie_consent/texts/notice' => 'Hi. <a href="%1">Policy</a>']);

        self::assertSame('Hi. Policy', $vm->getNoticeHtml());
    }

    public function testDialogIntroFallsBackToTheTranslationAndTakesAnOverride(): void
    {
        self::assertStringContainsString('we need your consent', $this->viewModel([])->getDialogIntro());
        self::assertSame(
            'Own intro',
            $this->viewModel(['nebula_cookie_consent/texts/dialog_intro' => ' Own intro '])->getDialogIntro()
        );
    }

    public function testCategoriesKeepTheirOrderAndOverrideTitleAndDescriptionIndividually(): void
    {
        $categories = $this->viewModel([
            'nebula_cookie_consent/texts/marketing_title' => 'Ads',
            'nebula_cookie_consent/texts/statistics_description' => 'Counts visits.',
        ])->getCategories();

        self::assertSame(
            ['necessary', 'preferences', 'statistics', 'marketing'],
            array_column($categories, 'key')
        );
        self::assertSame('Ads', $categories[3]['title']);
        self::assertStringContainsString('track visitors', $categories[3]['description']);
        self::assertSame('Counts visits.', $categories[2]['description']);
        self::assertSame('Statistic cookies', $categories[2]['title']);
    }

    public function testCookieListKeepsNamedRowsAndIgnoresGarbage(): void
    {
        $json = (string) json_encode([
            ['category' => 'statistics', 'name' => '_ga', 'provider' => 'Google', 'purpose' => 'Counts', 'duration' => '2 years'],
            ['category' => 'marketing', 'name' => ' '],
            'junk',
            ['name' => 'x', 'category' => ['array']],
        ]);

        $cookies = $this->viewModel([Config::XML_PATH_COOKIE_LIST => $json])->getCookies();

        self::assertSame(['_ga', 'x'], array_column($cookies, 'name'));
        self::assertSame('', $cookies[1]['category']);
        self::assertSame('Google', $cookies[0]['provider']);
    }

    public function testBrokenOrEmptyCookieListGivesNoRows(): void
    {
        $known = (new KnownCookies())->getAll();
        self::assertSame($known, $this->viewModel([])->getCookies());
        self::assertSame($known, $this->viewModel([Config::XML_PATH_COOKIE_LIST => '{nope'])->getCookies());
    }

    public function testConfigListsCookieNamesOfSwitchableCategoriesOnly(): void
    {
        $json = (string) json_encode([
            ['category' => 'statistics', 'name' => '_ga'],
            ['category' => 'statistics', 'name' => '_ga_*'],
            ['category' => 'marketing', 'name' => '_fbp'],
            ['category' => 'necessary', 'name' => 'PHPSESSID'],
            ['category' => '', 'name' => 'mystery'],
        ]);

        $cookies = $this->viewModel([Config::XML_PATH_COOKIE_LIST => $json])->getConfig()['cookies'];

        self::assertSame(
            ['preferences' => [], 'statistics' => ['_ga', '_ga_*'], 'marketing' => ['_fbp']],
            $cookies
        );
    }

    public function testConfigFallsBackToShippedCookieNamesWhenNoneDeclared(): void
    {
        $cookies = $this->viewModel([])->getConfig()['cookies'];

        self::assertContains('_ga', $cookies['statistics']);
        self::assertContains('_ga_*', $cookies['statistics']);
        self::assertContains('_gcl_au', $cookies['marketing']);
        self::assertNotContains('PHPSESSID', array_merge(...array_values($cookies)));
        self::assertSame([], array_filter(array_merge(...array_values($cookies)), static fn (string $n): bool => str_contains($n, '<')));
    }
}
