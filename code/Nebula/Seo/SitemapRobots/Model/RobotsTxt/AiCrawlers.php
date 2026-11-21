<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\RobotsTxt;

/**
 * The AI crawlers robots.txt knows about, one entry per user-agent token and purpose.
 *
 * Presets builds the robots.txt groups and the admin grid from this list, and a crawler report
 * can read the same IP list and documentation URLs. Add a bot here and nowhere else.
 *
 * @phpstan-type Bot array{
 *     token: string,
 *     vendor: string,
 *     purpose: string,
 *     ipListUrl: ?string,
 *     ipListNote: ?string,
 *     docsUrl: string,
 *     checked: string,
 *     ignoresRobots: bool
 * }
 */
class AiCrawlers
{
    /** Answers and search results: blocking these removes the shop from AI search. */
    public const PURPOSE_SEARCH = 'search';

    /** Fetches a page because a visitor asked an assistant to. Vendors say some of these may ignore robots.txt. */
    public const PURPOSE_USER = 'user';

    /** Collects pages to train models. */
    public const PURPOSE_TRAINING = 'training';

    /** The group of the shared AI training opt-out (Google, OpenAI, Microsoft and Anthropic, 2026-10-30). */
    public const USAGE_TRAINING_TOKEN = '__usage_ai-training';

    /** Shown instead of an IP list URL when the vendor publishes none. */
    public const NO_PUBLISHED_LIST = 'no published list';

    private const CHECKED = '2026-11-19';
    private const OPENAI_DOCS = 'https://platform.openai.com/docs/bots';
    private const ANTHROPIC_IPS = 'https://claude.com/crawling/bots.json';
    private const AMAZONBOT_IPS = 'https://developer.amazon.com/amazonbot/ip-addresses/';
    private const AMAZON_SEARCHBOT_IPS = 'https://developer.amazon.com/amazonbot/searchbot-ip-addresses/';
    private const AMAZON_USER_IPS = 'https://developer.amazon.com/amazonbot/live-ip-addresses/';
    private const ANTHROPIC_DOCS = 'https://support.anthropic.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler';
    private const PERPLEXITY_DOCS = 'https://docs.perplexity.ai/guides/bots';
    private const META_DOCS = 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers';
    private const AMAZON_DOCS = 'https://developer.amazon.com/amazonbot';
    private const GOOGLE_DOCS = 'https://developers.google.com/search/docs/crawling-indexing/overview-google-crawlers';
    private const APPLE_DOCS = 'https://support.apple.com/en-us/119829';
    private const COMMON_CRAWL_DOCS = 'https://commoncrawl.org/ccbot';
    private const BYTEDANCE_DOCS = 'https://www.bytedance.com/en/';

    /**
     * @return list<Bot>
     */
    public function all(): array
    {
        return [
            $this->bot('OAI-SearchBot', 'OpenAI', self::PURPOSE_SEARCH, 'https://openai.com/searchbot.json', self::OPENAI_DOCS),
            $this->bot('Claude-SearchBot', 'Anthropic', self::PURPOSE_SEARCH, self::ANTHROPIC_IPS, self::ANTHROPIC_DOCS),
            $this->bot('PerplexityBot', 'Perplexity', self::PURPOSE_SEARCH, 'https://www.perplexity.ai/perplexitybot.json', self::PERPLEXITY_DOCS),
            $this->bot('meta-webindexer', 'Meta', self::PURPOSE_SEARCH, null, self::META_DOCS),
            $this->bot('Amzn-SearchBot', 'Amazon', self::PURPOSE_SEARCH, self::AMAZON_SEARCHBOT_IPS, self::AMAZON_DOCS),
            $this->bot('ChatGPT-User', 'OpenAI', self::PURPOSE_USER, 'https://openai.com/chatgpt-user.json', self::OPENAI_DOCS, true),
            $this->bot('Claude-User', 'Anthropic', self::PURPOSE_USER, self::ANTHROPIC_IPS, self::ANTHROPIC_DOCS),
            $this->bot('Perplexity-User', 'Perplexity', self::PURPOSE_USER, 'https://www.perplexity.ai/perplexity-user.json', self::PERPLEXITY_DOCS, true),
            $this->bot('meta-externalfetcher', 'Meta', self::PURPOSE_USER, null, self::META_DOCS, true),
            $this->bot('Amzn-User', 'Amazon', self::PURPOSE_USER, self::AMAZON_USER_IPS, self::AMAZON_DOCS, true),
            $this->bot('GPTBot', 'OpenAI', self::PURPOSE_TRAINING, 'https://openai.com/gptbot.json', self::OPENAI_DOCS),
            $this->bot('ClaudeBot', 'Anthropic', self::PURPOSE_TRAINING, self::ANTHROPIC_IPS, self::ANTHROPIC_DOCS),
            $this->bot('CCBot', 'Common Crawl', self::PURPOSE_TRAINING, 'https://index.commoncrawl.org/ccbot.json', self::COMMON_CRAWL_DOCS),
            $this->bot('Google-Extended', 'Google', self::PURPOSE_TRAINING, null, self::GOOGLE_DOCS),
            $this->bot('Applebot-Extended', 'Apple', self::PURPOSE_TRAINING, 'https://search.developer.apple.com/applebot.json', self::APPLE_DOCS),
            $this->bot('meta-externalagent', 'Meta', self::PURPOSE_TRAINING, null, self::META_DOCS),
            $this->bot('Amazonbot', 'Amazon', self::PURPOSE_TRAINING, self::AMAZONBOT_IPS, self::AMAZON_DOCS),
            $this->bot('Bytespider', 'ByteDance', self::PURPOSE_TRAINING, null, self::BYTEDANCE_DOCS),
        ];
    }

    /**
     * @return list<Bot>
     */
    public function byPurpose(string $purpose): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (array $bot): bool => $bot['purpose'] === $purpose
        ));
    }

    /**
     * The config field id of a bot's override: lower case, letters and digits, underscores between.
     */
    public static function fieldId(string $token): string
    {
        return 'ai_bot_' . trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($token)), '_');
    }

    /**
     * @return Bot
     */
    private function bot(
        string $token,
        string $vendor,
        string $purpose,
        ?string $ipListUrl,
        string $docsUrl,
        bool $ignoresRobots = false
    ): array {
        return [
            'token' => $token,
            'vendor' => $vendor,
            'purpose' => $purpose,
            'ipListUrl' => $ipListUrl,
            'ipListNote' => $ipListUrl === null ? self::NO_PUBLISHED_LIST : null,
            'docsUrl' => $docsUrl,
            'checked' => self::CHECKED,
            'ignoresRobots' => $ignoresRobots,
        ];
    }
}
