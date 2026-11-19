<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\RobotsTxt;

use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\Presets;
use PHPUnit\Framework\TestCase;

class PresetsTest extends TestCase
{
    private const BASE = "User-agent: *\nDisallow: /sales/\n\n";

    private function presets(bool $enabled, bool $ai, bool $private, array $params = ['price']): Presets
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabledForWebsite')->willReturn($enabled);
        $config->method('isAiCrawlersBlocked')->willReturn($ai);
        $config->method('isPrivateUrlsDisallowed')->willReturn($private);
        $config->method('getFilterParams')->willReturn($params);

        return new Presets($config);
    }

    public function testMasterSwitchOffKeepsCoreValueByteForByte(): void
    {
        self::assertSame(self::BASE, $this->presets(false, true, true)->compose(self::BASE, 1));
    }

    public function testEnabledWithoutPresetsOnlyTrimsTheTail(): void
    {
        self::assertSame("User-agent: *\nDisallow: /sales/", $this->presets(true, false, false)->compose(self::BASE, 1));
    }

    public function testAiCrawlersPresetIsOneGroupDisallowingEverything(): void
    {
        $presets = $this->presets(true, true, false);
        $text = $presets->compose(self::BASE, 1);

        self::assertStringStartsWith("User-agent: *\nDisallow: /sales/\n\n# Nebula preset: AI crawlers\n", $text);
        self::assertStringContainsString("User-agent: GPTBot\n", $text);
        self::assertStringContainsString("User-agent: ClaudeBot\n", $text);
        self::assertStringContainsString("User-agent: Google-Extended\n", $text);
        self::assertStringContainsString("User-agent: CCBot\n", $text);
        self::assertStringEndsWith("User-agent: meta-externalagent\nDisallow: /", $text);
    }

    public function testPrivatePresetDisallowsPathsAndEachFilterParameter(): void
    {
        $text = $this->presets(true, false, true, ['price', 'product_list_order'])->compose('', 1);

        self::assertSame(
            "\n\n# Nebula preset: checkout, account, search and filter URLs\nUser-agent: *\n"
            . "Disallow: /checkout/\nDisallow: /customer/\nDisallow: /catalogsearch/\nDisallow: /search/\n"
            . "Disallow: /*?*price=\nDisallow: /*?*product_list_order=",
            $text
        );
    }

    public function testComposeIsTheBasePlusTheEnabledSegments(): void
    {
        $presets = $this->presets(true, false, true);
        $segments = $presets->segments(1);

        self::assertSame([Presets::AI_CRAWLERS, Presets::PRIVATE_URLS], array_column($segments, 'preset'));
        self::assertSame([false, true], array_column($segments, 'enabled'));
        self::assertSame(rtrim(self::BASE) . $segments[1]['text'], $presets->compose(self::BASE, 1));
    }

    public function testSegmentsAreDisabledWhileTheMasterSwitchIsOff(): void
    {
        self::assertSame([false, false], array_column($this->presets(false, true, true)->segments(1), 'enabled'));
    }
}
