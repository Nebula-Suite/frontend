<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Model\GatedScripts;
use Nebula\CookieConsent\Model\KnownCookies;
use PHPUnit\Framework\TestCase;

class KnownCookiesTest extends TestCase
{
    private const LOCALES = ['en_US', 'de_DE', 'es_ES', 'fr_FR', 'it_IT', 'nl_NL', 'pl_PL'];

    public function testEveryRowIsCompleteAndInAKnownCategory(): void
    {
        $categories = array_merge(['necessary'], GatedScripts::CATEGORIES);
        foreach ((new KnownCookies())->getAll() as $row) {
            self::assertContains($row['category'], $categories, $row['name']);
            foreach (['name', 'provider', 'purpose', 'duration'] as $field) {
                self::assertNotSame('', $row[$field], $row['name'] . ' ' . $field);
            }
        }
    }

    public function testNamesAreUnique(): void
    {
        $names = array_column((new KnownCookies())->getAll(), 'name');
        self::assertSame($names, array_values(array_unique($names)));
    }

    public function testCoversTheProvidersTheIssueNames(): void
    {
        $providers = array_unique(array_column((new KnownCookies())->getAll(), 'provider'));
        foreach (['Magento', 'Google Analytics', 'Google Ads', 'Meta', 'Microsoft Advertising', 'Microsoft Clarity', 'Hotjar'] as $name) {
            self::assertContains($name, $providers);
        }
    }

    public function testPurposesAndLifetimesAreTranslatedInAllLocales(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/Model/KnownCookies.php');
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $matches);
        $strings = array_unique(array_map('stripslashes', $matches[1]));
        self::assertNotEmpty($strings);

        foreach (self::LOCALES as $locale) {
            $file = fopen(dirname(__DIR__, 2) . '/i18n/' . $locale . '.csv', 'r');
            $translated = [];
            while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
                if (isset($row[1]) && $row[1] !== '') {
                    $translated[$row[0]] = $row[1];
                }
            }
            fclose($file);
            foreach ($strings as $string) {
                self::assertArrayHasKey($string, $translated, $locale . ': ' . $string);
            }
        }
    }
}
