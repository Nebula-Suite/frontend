<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\ViewModel\Consent;
use PHPUnit\Framework\TestCase;

class ConsentViewModelTest extends TestCase
{
    /**
     * @param array<string, string|null> $values
     */
    private function viewModel(array $values, bool $enabled = false): Consent
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $values[$path] ?? null
        );

        return new Consent(new Config($scopeConfig));
    }

    public function testReadsStoredSettings(): void
    {
        $vm = $this->viewModel([
            Config::XML_PATH_PRIVACY_URL => ' /privacy ',
            Config::XML_PATH_POLICY_VERSION => '3',
            Config::XML_PATH_LIFETIME => '90',
        ], true);

        self::assertSame(
            ['enabled' => true, 'privacyUrl' => '/privacy', 'policyVersion' => 3, 'lifetimeDays' => 90],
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
    }

    public function testJsonIsDecodableAndCarriesTheSameConfig(): void
    {
        $vm = $this->viewModel([Config::XML_PATH_PRIVACY_URL => '/privacy']);

        self::assertSame($vm->getConfig(), json_decode($vm->getConfigJson(), true));
    }
}
