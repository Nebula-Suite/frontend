<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\StoreDetails;

use Magento\Directory\Model\RegionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\RichSnippets\Model\StoreDetails\ConfigStoreDetails;
use PHPUnit\Framework\TestCase;

class ConfigStoreDetailsTest extends TestCase
{
    public function testAHandleGetsTheNetworkPrefixAndAUrlIsKept(): void
    {
        self::assertSame('https://facebook.com/degouw/', ConfigStoreDetails::socialUrl('degouw', 'https://facebook.com/'));
        self::assertSame('https://x.test/a', ConfigStoreDetails::socialUrl('https://x.test/a', 'https://facebook.com/'));
        self::assertSame('', ConfigStoreDetails::socialUrl('', 'https://facebook.com/'));
    }

    public function testTheHoursLineCountsOnlyWithADayCode(): void
    {
        self::assertSame(['Mo-Fr 08:00-17:00'], $this->details(['general/store_information/hours' => 'Mo-Fr 08:00 - 17:00'])->getOpeningHours());
        self::assertSame([], $this->details(['general/store_information/hours' => '08:00 - 17:00'])->getOpeningHours());
    }

    public function testTheDailyTableFillsAnEmptyDayFromTheHoursLine(): void
    {
        $details = $this->details([
            'siteation_storeinfo/opening_hours/enabled' => '1',
            'siteation_storeinfo/opening_hours/daily_hours' => '[{"day":"Mo","hours":"07:30 - 16:30"},{"day":"Tu","hours":""},{"day":"Su","hours":"closed"}]',
            'general/store_information/hours' => '08:00 - 17:00',
        ]);

        self::assertSame(['Mo 07:30-16:30', 'Tu 08:00-17:00'], $details->getOpeningHours());
    }

    public function testEmptyAddressPartsAreLeftOut(): void
    {
        $details = $this->details([
            'general/store_information/street_line1' => 'Industrieweg 1',
            'general/store_information/city' => 'Nijkerk',
            'general/store_information/region_id' => '',
            'general/store_information/country_id' => 'NL',
        ]);

        self::assertSame(
            ['streetAddress' => 'Industrieweg 1', 'addressLocality' => 'Nijkerk', 'addressCountry' => 'NL'],
            $details->getAddress()
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function details(array $values): ConfigStoreDetails
    {
        $scopeConfig = self::createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path): ?string => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(static fn (string $path): bool => ($values[$path] ?? '') === '1');

        return new ConfigStoreDetails($scopeConfig, self::createStub(RegionFactory::class));
    }
}
