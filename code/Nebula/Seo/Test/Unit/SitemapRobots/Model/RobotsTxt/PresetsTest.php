<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\RobotsTxt;

use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Config\Source\AiBotPolicy;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\AiCrawlers;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\Presets;
use PHPUnit\Framework\TestCase;

class PresetsTest extends TestCase
{
    private const BASE = "User-agent: *\nDisallow: /sales/\n\n";

    /**
     * @param array<string, string> $botPolicies field id => policy
     */
    private function presets(
        bool $enabled,
        bool $trainingBlocked,
        bool $private,
        array $params = ['price'],
        array $botPolicies = []
    ): Presets {
        $config = $this->createStub(Config::class);
        $config->method('isEnabledForWebsite')->willReturn($enabled);
        $config->method('isAiTrainingBlocked')->willReturn($trainingBlocked);
        $config->method('getAiBotPolicy')->willReturnCallback(
            static fn (string $fieldId): string => $botPolicies[$fieldId] ?? AiBotPolicy::FOLLOW
        );
        $config->method('isPrivateUrlsDisallowed')->willReturn($private);
        $config->method('getFilterParams')->willReturn($params);

        return new Presets($config, new AiCrawlers());
    }

    public function testMasterSwitchOffKeepsCoreValueByteForByte(): void
    {
        self::assertSame(self::BASE, $this->presets(false, true, true)->compose(self::BASE, 1));
    }

    public function testEnabledWithoutPresetsOnlyTrimsTheTail(): void
    {
        self::assertSame("User-agent: *\nDisallow: /sales/", $this->presets(true, false, false)->compose(self::BASE, 1));
    }

    public function testDefaultAllowsEveryAiCrawler(): void
    {
        $presets = $this->presets(true, false, false);

        self::assertSame("User-agent: *\nDisallow: /sales/", $presets->compose(self::BASE, 1));
        self::assertNotContains('disallow', $presets->aiBotResults(1));
    }

    public function testTrainingSwitchBlocksOnlyTrainingBotsAndTheSharedGroup(): void
    {
        $presets = $this->presets(true, true, false);
        $text = $presets->compose(self::BASE, 1);

        self::assertStringStartsWith("User-agent: *\nDisallow: /sales/\n\n# Nebula preset: AI training crawlers\n", $text);
        foreach (['GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'Applebot-Extended', 'meta-externalagent', 'Amazonbot', 'Bytespider', '__usage_ai-training'] as $token) {
            self::assertStringContainsString("User-agent: {$token}\nDisallow: /", $text);
        }
        foreach (['OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'PerplexityBot', 'anthropic-ai'] as $token) {
            self::assertStringNotContainsString($token, $text);
        }
        self::assertStringEndsWith("User-agent: __usage_ai-training\nDisallow: /", $text);
        self::assertSame(9, substr_count($text, "Disallow: /\n") + 1);
    }

    public function testSearchBotOverrideBlocksThatBotWhileTrainingIsAllowed(): void
    {
        $presets = $this->presets(true, false, false, ['price'], ['ai_bot_oai_searchbot' => AiBotPolicy::DISALLOW]);

        self::assertSame(
            "\n\n# Nebula preset: AI crawler overrides\n\nUser-agent: OAI-SearchBot\nDisallow: /",
            $presets->compose('', 1)
        );
    }

    public function testTrainingBotSetToAllowKeepsItsOwnAllowGroupWhileTheSwitchIsOn(): void
    {
        $text = $this->presets(true, true, false, ['price'], ['ai_bot_ccbot' => AiBotPolicy::ALLOW])->compose('', 1);

        self::assertStringContainsString("User-agent: CCBot\nAllow: /", $text);
        self::assertStringNotContainsString("User-agent: CCBot\nDisallow", $text);
        self::assertStringContainsString("User-agent: GPTBot\nDisallow: /", $text);
    }

    public function testAllowedTrainingBotRepeatsThePrivateDisallowLinesInItsOwnGroup(): void
    {
        $text = $this->presets(true, true, true, ['price'], ['ai_bot_ccbot' => AiBotPolicy::ALLOW])->compose('', 1);

        self::assertStringContainsString(
            "User-agent: CCBot\nAllow: /\nDisallow: /checkout/\nDisallow: /customer/\n"
            . "Disallow: /catalogsearch/\nDisallow: /search/\nDisallow: /*?*price=\n\nUser-agent: ",
            $text
        );
        self::assertStringContainsString("User-agent: GPTBot\nDisallow: /\n\n", $text);
    }

    public function testAllowedTrainingBotGetsNoPrivateLinesWhilePrivatePresetIsOff(): void
    {
        $text = $this->presets(true, true, false, ['price'], ['ai_bot_ccbot' => AiBotPolicy::ALLOW])->compose('', 1);

        self::assertStringContainsString("User-agent: CCBot\nAllow: /\n\nUser-agent: ", $text);
    }

    public function testDisallowOnATrainingBotIsNotWrittenTwiceWhileTheSwitchIsOn(): void
    {
        $text = $this->presets(true, true, false, ['price'], ['ai_bot_gptbot' => AiBotPolicy::DISALLOW])->compose('', 1);

        self::assertSame(1, substr_count($text, 'User-agent: GPTBot'));
        self::assertStringNotContainsString('AI crawler overrides', $text);
    }

    public function testBotResultsPerPolicy(): void
    {
        $results = $this->presets(true, true, false, ['price'], [
            'ai_bot_claude_user' => AiBotPolicy::DISALLOW,
            'ai_bot_gptbot' => AiBotPolicy::ALLOW,
        ])->aiBotResults(1);

        self::assertSame('allow', $results['OAI-SearchBot']);
        self::assertSame('disallow', $results['Claude-User']);
        self::assertSame('allow', $results['GPTBot']);
        self::assertSame('disallow', $results['ClaudeBot']);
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

        self::assertSame([Presets::AI_TRAINING, Presets::AI_OVERRIDES, Presets::PRIVATE_URLS], array_column($segments, 'preset'));
        self::assertSame([false, false, true], array_column($segments, 'enabled'));
        self::assertSame(rtrim(self::BASE) . $segments[2]['text'], $presets->compose(self::BASE, 1));
    }

    public function testSegmentsAreDisabledWhileTheMasterSwitchIsOff(): void
    {
        self::assertSame([false, false, false], array_column($this->presets(false, true, true)->segments(1), 'enabled'));
    }
}
