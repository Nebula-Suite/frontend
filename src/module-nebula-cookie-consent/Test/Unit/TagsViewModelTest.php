<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\ScannerConfig;
use Nebula\CookieConsent\Model\SuccessOrders;
use Nebula\CookieConsent\Plugin\GoogleGtag\SuppressAdwords;
use Nebula\CookieConsent\Plugin\GoogleGtag\SuppressAnalytics;
use Nebula\CookieConsent\ViewModel\Tags;
use PHPUnit\Framework\TestCase;

class TagsViewModelTest extends TestCase
{
    private const SETTINGS = [
        'google/gtag/analytics4/measurement_id' => 'G-ABC123',
        'google/gtag/adwords/conversion_id' => 'AW-99',
        'google/gtag/adwords/conversion_label' => 'lbl',
        Config::XML_PATH_REGIONS => 'DE, NL',
    ];

    /**
     * @param array<string, string> $values
     * @param string[] $activeFlags
     */
    private function scopeConfig(array $values, array $activeFlags = [], bool $enabled = true): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path) => $path === Config::XML_PATH_ENABLED ? $enabled : in_array($path, $activeFlags, true)
        );

        return $scopeConfig;
    }

    private function tags(
        ScopeConfigInterface $scopeConfig,
        ?array $orders = null,
        string $action = 'cms_index_index'
    ): Tags {
        $successOrders = $this->createStub(SuccessOrders::class);
        $successOrders->method('getTrackingData')->willReturn($orders);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);

        return new Tags(new Config($scopeConfig), $scopeConfig, $successOrders, $request);
    }

    public function testEmptyWhenNoGoogleTagIsActive(): void
    {
        self::assertSame(
            ['regions' => ['DE', 'NL'], 'ga' => null, 'ads' => null],
            $this->tags($this->scopeConfig(self::SETTINGS))->getTags()
        );
    }

    public function testAnActiveTagWithoutIdIsLeftOut(): void
    {
        $tags = $this->tags($this->scopeConfig([], ['google/gtag/analytics4/active', 'google/gtag/adwords/active']));

        self::assertNull($tags->getTags()['ga']);
        self::assertNull($tags->getTags()['ads']);
    }

    public function testAnalyticsAndAdsOnAnOrdinaryPage(): void
    {
        $result = $this->tags($this->scopeConfig(
            self::SETTINGS,
            ['google/gtag/analytics4/active', 'google/gtag/adwords/active']
        ))->getTags();

        self::assertSame(['id' => 'G-ABC123', 'orders' => null], $result['ga']);
        self::assertSame(['id' => 'AW-99', 'label' => 'lbl', 'conversion' => false], $result['ads']);
    }

    public function testSuccessPageCarriesOrdersAndTheConversion(): void
    {
        $orders = ['orders' => [['transaction_id' => '1000001', 'value' => 9.5]], 'products' => [['item_id' => 'sku']]];
        $result = $this->tags(
            $this->scopeConfig(self::SETTINGS, ['google/gtag/analytics4/active', 'google/gtag/adwords/active']),
            $orders,
            'checkout_onepage_success'
        )->getTags();

        self::assertSame($orders, $result['ga']['orders'] ?? null);
        self::assertTrue($result['ads']['conversion'] ?? false);
    }

    public function testScanSettingsOnlyWhileTheScannerIsOn(): void
    {
        $scopeConfig = $this->scopeConfig(self::SETTINGS);
        $request = $this->createStub(Http::class);
        $scan = ['endpoint' => '/nebula_consent/scanner/report/', 'known' => ['PHPSESSID']];
        foreach ([true, false] as $on) {
            $scanner = $this->createStub(ScannerConfig::class);
            $scanner->method('isEnabled')->willReturn($on);
            $scanner->method('getFrontendData')->willReturn($scan);
            $tags = new Tags(new Config($scopeConfig), $scopeConfig, $this->createStub(SuccessOrders::class), $request, $scanner);

            self::assertSame($on ? $scan : null, $tags->getTags()['scan'] ?? null);
        }
    }

    public function testJsonRoundTrips(): void
    {
        $tags = $this->tags($this->scopeConfig(self::SETTINGS, ['google/gtag/analytics4/active']));

        self::assertSame($tags->getTags(), json_decode($tags->getTagsJson(), true));
    }

    public function testCoreOutputIsSilencedOnlyWhileEnabled(): void
    {
        $subject = new \stdClass();
        foreach ([true, false] as $enabled) {
            $config = new Config($this->scopeConfig([], [], $enabled));
            $analytics = new SuppressAnalytics($config);
            $ads = new SuppressAdwords($config);

            self::assertSame($enabled ? false : '{"a":1}', $analytics->afterGetAnalyticsData($subject, '{"a":1}'));
            self::assertSame(!$enabled, $ads->afterIsGoogleAdwordsActive($subject, true));
            self::assertSame(!$enabled, $ads->afterIsGoogleAdwordsConfigurable($subject, true));
        }
    }
}
