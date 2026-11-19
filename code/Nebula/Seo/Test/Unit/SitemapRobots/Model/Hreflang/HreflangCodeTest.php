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
        ];
    }

    #[DataProvider('locales')]
    public function testFromLocale(string $locale, string $expected): void
    {
        $code = new HreflangCode($this->createStub(ScopeConfigInterface::class));

        self::assertSame($expected, $code->fromLocale($locale));
    }
}
