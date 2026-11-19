<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\RobotsTxt;

use Nebula\Seo\SitemapRobots\Model\RobotsTxt\AiCrawlers;
use PHPUnit\Framework\TestCase;

class AiCrawlersTest extends TestCase
{
    public function testEveryTokenHasAPurposeAndASourceUrl(): void
    {
        $purposes = [AiCrawlers::PURPOSE_SEARCH, AiCrawlers::PURPOSE_USER, AiCrawlers::PURPOSE_TRAINING];
        foreach ((new AiCrawlers())->all() as $bot) {
            self::assertNotSame('', $bot['token']);
            self::assertContains($bot['purpose'], $purposes, $bot['token']);
            self::assertMatchesRegularExpression('#^https://#', $bot['docsUrl'], $bot['token']);
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $bot['checked'], $bot['token']);
            self::assertTrue($bot['ipListUrl'] === null || str_starts_with($bot['ipListUrl'], 'https://'), $bot['token']);
        }
    }

    public function testTokensAndFieldIdsAreUnique(): void
    {
        $bots = (new AiCrawlers())->all();
        $tokens = array_column($bots, 'token');
        $fieldIds = array_map(static fn (array $bot): string => AiCrawlers::fieldId($bot['token']), $bots);

        self::assertSame($tokens, array_values(array_unique($tokens)));
        self::assertSame($fieldIds, array_values(array_unique($fieldIds)));
    }

    public function testRegistryHoldsTheFivePlusFiveAndEightBots(): void
    {
        $crawlers = new AiCrawlers();

        self::assertCount(5, $crawlers->byPurpose(AiCrawlers::PURPOSE_SEARCH));
        self::assertCount(5, $crawlers->byPurpose(AiCrawlers::PURPOSE_USER));
        self::assertCount(8, $crawlers->byPurpose(AiCrawlers::PURPOSE_TRAINING));
        self::assertNotContains('anthropic-ai', array_column($crawlers->all(), 'token'));
    }

    public function testFieldIdIsASafeConfigKey(): void
    {
        self::assertSame('ai_bot_oai_searchbot', AiCrawlers::fieldId('OAI-SearchBot'));
        self::assertSame('ai_bot_google_extended', AiCrawlers::fieldId('Google-Extended'));
    }
}
