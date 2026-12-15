<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Geo\Scope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GeoScopeTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function visitors(): array
    {
        return [
            'no regions asks everywhere' => ['', 'BR', '', true],
            'Swiss visitor in the list' => ['EEA, UK, CH', 'CH', '', true],
            'German visitor via EEA' => ['EEA, UK, CH', 'de', '', true],
            'British visitor via UK' => ['EEA, UK, CH', 'GB', '', true],
            'visitor outside the list' => ['EEA, UK, CH', 'BR', '', false],
            'US visitor, state listed' => ['EEA, US-CA', 'US', 'ca', true],
            'US visitor, other state' => ['EEA, US-CA', 'US', 'TX', false],
            'US visitor, state unknown' => ['EEA, US-CA', 'US', '', false],
            'whole US listed' => ['US', 'US', 'TX', true],
            'state code of another country does not match' => ['US-CA', 'CA', '', false],
            'missing header is asked' => ['CH', '', '', true],
            'XX is asked' => ['CH', 'XX', '', true],
            'Tor (T1) is asked' => ['CH', 'T1', '', true],
            'junk is asked' => ['CH', 'not a country', '', true],
        ];
    }

    #[DataProvider('visitors')]
    public function testAppliesByCountryAndRegion(string $regions, string $country, string $region, bool $expected): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($regions);

        self::assertSame($expected, (new Scope(new Config($scopeConfig)))->applies($country, $region));
    }
}
