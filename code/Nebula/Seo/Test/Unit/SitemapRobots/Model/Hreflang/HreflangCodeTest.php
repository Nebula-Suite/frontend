<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Hreflang;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\SitemapRobots\Model\Hreflang\HreflangCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HreflangCodeTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function locales(): array
    {
        return [
            'language and region' => ['nl_NL', 'nl-NL'],
            'already hyphenated' => ['de-de', 'de-DE'],
            'language only' => ['fr', 'fr'],
            'script and region' => ['zh_Hans_CN', 'zh-Hans-CN'],
            'whitespace' => ['  en_GB ', 'en-GB'],
            'no language' => ['_DE', ''],
            'empty' => ['', ''],
            'numeric region' => ['es_419', 'es-419'],
            'variant' => ['ca_ES_valencia', 'ca-ES-VALENCIA'],
            'language too long' => ['english_GB', ''],
            'digits as language' => ['12_NL', ''],
            'region too long' => ['nl_NLD', ''],
            'stray characters' => ['nl_N!', ''],
        ];
    }

    #[DataProvider('locales')]
    public function testFromLocale(string $locale, string $expected): void
    {
        $code = new HreflangCode($this->createStub(ScopeConfigInterface::class));

        self::assertSame($expected, $code->fromLocale($locale));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function codes(): array
    {
        return [
            'language' => ['en', true],
            'three letter language' => ['fil', true],
            'language and region' => ['en-GB', true],
            'script and region' => ['zh-Hant-TW', true],
            'UN M.49 region' => ['es-419', true],
            'variant' => ['sl-IT-nedis', true],
            'underscore' => ['en_GB', false],
            'lower case region' => ['en-gb', false],
            'x-default is not a language' => ['x-default', false],
            'private use' => ['en-x-custom', false],
            'empty' => ['', false],
            'trailing hyphen' => ['en-', false],
        ];
    }

    #[DataProvider('codes')]
    public function testIsValid(string $code, bool $expected): void
    {
        self::assertSame($expected, HreflangCode::isValid($code));
    }
}
