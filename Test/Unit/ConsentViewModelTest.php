<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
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

        return new Consent(new Config($scopeConfig), $storeManager, $escaper);
    }

    public function testReadsStoredSettings(): void
    {
        $vm = $this->viewModel([
            Config::XML_PATH_PRIVACY_URL => ' /privacy ',
            Config::XML_PATH_POLICY_VERSION => '3',
            Config::XML_PATH_LIFETIME => '90',
            Config::XML_PATH_CORE_COOKIE_LIFETIME => '3600',
        ], true, '2');

        self::assertSame(
            [
                'enabled' => true,
                'privacyUrl' => '/privacy',
                'policyVersion' => 3,
                'lifetimeDays' => 90,
                'websiteId' => 2,
                'coreCookieLifetime' => 3600,
            ],
            $vm->getConfig()
        );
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

    public function testNoticeKeepsTheCookiePolicyLink(): void
    {
        $html = $this->viewModel([Config::XML_PATH_PRIVACY_URL => '/privacy'])->getNoticeHtml();

        self::assertStringContainsString('<a href="/privacy"', $html);
        self::assertStringContainsString('nebula-cookie-consent__link', $html);
    }

    public function testNoticeDropsTheAnchorWithoutAPrivacyUrl(): void
    {
        $html = $this->viewModel([])->getNoticeHtml();

        self::assertStringNotContainsString('<a', $html);
        self::assertStringContainsString('Cookie Policy', $html);
    }
}
