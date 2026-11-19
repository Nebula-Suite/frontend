<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\RobotsTxt;

use Nebula\Seo\SitemapRobots\Model\Config;

/**
 * Turns a website's robots.txt preset settings into the text appended after the core
 * "Edit custom instruction of robots.txt File" value.
 *
 * Both the served /robots.txt (Plugin\Robots\AppendPresets) and the admin preview build from
 * segments(), so the preview cannot drift from what crawlers get.
 */
class Presets
{
    public const AI_CRAWLERS = 'block_ai_crawlers';
    public const PRIVATE_URLS = 'disallow_private';

    /**
     * AI training and answer-engine crawlers that honour robots.txt. One group, so a crawler
     * missing from this list is the only change needed to cover it.
     */
    public const AI_USER_AGENTS = [
        'GPTBot',
        'ChatGPT-User',
        'OAI-SearchBot',
        'ClaudeBot',
        'anthropic-ai',
        'Google-Extended',
        'CCBot',
        'PerplexityBot',
        'Applebot-Extended',
        'Bytespider',
        'meta-externalagent',
    ];

    /** Checkout, account and search pages: no search value, and per-visitor content. */
    public const PRIVATE_PATHS = [
        '/checkout/',
        '/customer/',
        '/catalogsearch/',
        '/search/',
    ];

    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * Every preset in output order, enabled or not. Each text starts with a blank line, so the
     * served file is the base followed by the enabled texts, whatever the base ends with.
     *
     * @return list<array{preset: string, enabled: bool, text: string}>
     */
    public function segments(int $websiteId): array
    {
        $enabled = $this->config->isEnabledForWebsite($websiteId);

        return [
            [
                'preset' => self::AI_CRAWLERS,
                'enabled' => $enabled && $this->config->isAiCrawlersBlocked($websiteId),
                'text' => "\n\n" . $this->aiCrawlersBlock(),
            ],
            [
                'preset' => self::PRIVATE_URLS,
                'enabled' => $enabled && $this->config->isPrivateUrlsDisallowed($websiteId),
                'text' => "\n\n" . $this->privateUrlsBlock($this->config->getFilterParams($websiteId)),
            ],
        ];
    }

    /**
     * The robots.txt instructions for a website: the core custom instructions plus its presets.
     */
    public function compose(string $base, int $websiteId): string
    {
        if (!$this->config->isEnabledForWebsite($websiteId)) {
            return $base;
        }
        $enabled = array_filter($this->segments($websiteId), static fn (array $s): bool => $s['enabled']);

        return rtrim($base) . implode('', array_column($enabled, 'text'));
    }

    public function aiCrawlersBlock(): string
    {
        $lines = ['# Nebula preset: AI crawlers'];
        foreach (self::AI_USER_AGENTS as $agent) {
            $lines[] = 'User-agent: ' . $agent;
        }
        $lines[] = 'Disallow: /';

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $filterParams query parameters of layered navigation, sorting and paging size
     */
    public function privateUrlsBlock(array $filterParams): string
    {
        $lines = ['# Nebula preset: checkout, account, search and filter URLs', 'User-agent: *'];
        foreach (self::PRIVATE_PATHS as $path) {
            $lines[] = 'Disallow: ' . $path;
        }
        foreach ($filterParams as $param) {
            $lines[] = 'Disallow: /*?*' . $param . '=';
        }

        return implode("\n", $lines);
    }
}
