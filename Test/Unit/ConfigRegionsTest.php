<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\CookieConsent\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigRegionsTest extends TestCase
{
    /**
     * @return array<string, array{string|null, string[]}>
     */
    public static function regions(): array
    {
        return [
            'unset means everywhere' => [null, []],
            'blank' => ['  ', []],
            'list' => ['DE, NL', ['DE', 'NL']],
            'lower case, mixed separators' => ["de;nl\nfr  us-ca", ['DE', 'NL', 'FR', 'US-CA']],
            'duplicates collapse' => ['DE,de,DE', ['DE']],
            'UK is Great Britain' => ['UK, CH', ['GB', 'CH']],
            'EU names its 27 countries' => ['EU', Config::REGION_GROUPS['EU']],
            'EEA adds Iceland, Liechtenstein and Norway' => ['EEA, de', array_values(array_unique(array_merge(Config::REGION_GROUPS['EEA'], ['DE'])))],
            'groups mix with states' => ['UK, us-ca', ['GB', 'US-CA']],
            'junk is dropped' => ['DEU, <script>, 1, EU-', []],
        ];
    }

    /**
     * @param string[] $expected
     */
    #[DataProvider('regions')]
    public function testParsesRegionCodes(?string $stored, array $expected): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        self::assertSame($expected, (new Config($scopeConfig))->getRegions());
    }
}
