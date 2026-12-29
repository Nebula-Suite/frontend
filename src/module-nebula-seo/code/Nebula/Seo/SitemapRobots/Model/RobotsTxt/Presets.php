<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\RobotsTxt;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Config\Source\AiBotPolicy;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\FilterProvider;

/**
 * Turns a website's robots.txt preset settings into the text appended after the core
 * "Edit custom instruction of robots.txt File" value.
 *
 * Both the served /robots.txt (Plugin\Robots\AppendPresets) and the admin preview build from
 * segments(), so the preview cannot drift from what crawlers get.
 */
class Presets
{
    public const AI_TRAINING = 'block_ai_training';
    public const AI_OVERRIDES = 'ai_bot_overrides';
    public const PRIVATE_URLS = 'disallow_private';

    /** Checkout, account and search pages: no search value, and per-visitor content. */
    public const PRIVATE_PATHS = [
        '/checkout/',
        '/customer/',
        '/catalogsearch/',
        '/search/',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly AiCrawlers $aiCrawlers,
        private readonly FilterProvider $filters,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The query parameters the private URLs preset disallows: the configured ones, plus every
     * parameter the filter noindex rule watches in all store views of the website. A parameter
     * a store view keeps indexable is left out, because a crawler can't index what it can't fetch.
     *
     * @return list<string>
     */
    public function filterParams(int $websiteId): array
    {
        $watched = null;
        foreach ($this->storeManager->getStores() as $store) {
            if ((int) $store->getWebsiteId() !== $websiteId) {
                continue;
            }
            $forStore = $this->filters->watched((int) $store->getId());
            $watched = $watched === null ? $forStore : array_intersect($watched, $forStore);
        }

        return array_values(array_unique([...$this->config->getFilterParams($websiteId), ...($watched ?? [])]));
    }

    /**
     * Every preset in output order, enabled or not. Each text starts with a blank line, so the
     * served file is the base followed by the enabled texts, whatever the base ends with.
     * The training text is there with its switch off too, for the preview to show before Save.
     *
     * @return list<array{preset: string, enabled: bool, text: string}>
     */
    public function segments(int $websiteId): array
    {
        $enabled = $this->config->isEnabledForWebsite($websiteId);

        $training = $this->aiTrainingBlock($websiteId);
        $overrides = $this->aiOverridesBlock($websiteId);

        return [
            [
                'preset' => self::AI_TRAINING,
                'enabled' => $enabled && $this->config->isAiTrainingBlocked($websiteId),
                'text' => "\n\n" . $training,
            ],
            [
                'preset' => self::AI_OVERRIDES,
                'enabled' => $enabled && $overrides !== '',
                'text' => "\n\n" . $overrides,
            ],
            [
                'preset' => self::PRIVATE_URLS,
                'enabled' => $enabled && $this->config->isPrivateUrlsDisallowed($websiteId),
                'text' => "\n\n" . $this->privateUrlsBlock($this->filterParams($websiteId)),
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

    /**
     * What each AI crawler gets, per bot: 'allow' or 'disallow'. A bot follows its purpose default
     * (search and user fetch bots allowed, training bots by the switch) unless it has an override.
     *
     * @param bool|null $trainingBlocked the training switch to assume, or null for the saved one
     * @return array<string, string> token => AiBotPolicy::ALLOW or AiBotPolicy::DISALLOW
     */
    public function aiBotResults(int $websiteId, ?bool $trainingBlocked = null): array
    {
        $trainingBlocked ??= $this->config->isAiTrainingBlocked($websiteId);
        $results = [];
        foreach ($this->aiCrawlers->all() as $bot) {
            $policy = $this->config->getAiBotPolicy(AiCrawlers::fieldId($bot['token']), $websiteId);
            $default = $bot['purpose'] === AiCrawlers::PURPOSE_TRAINING && $trainingBlocked
                ? AiBotPolicy::DISALLOW
                : AiBotPolicy::ALLOW;
            $results[$bot['token']] = $policy === AiBotPolicy::FOLLOW ? $default : $policy;
        }

        return $results;
    }

    /**
     * What the switch adds when on: one group per training crawler it blocks, then the shared
     * training opt-out group. A training bot set to Allow gets its own Allow group, which a
     * crawler that honours the shared group needs to stay out of it. A bot with its own group ignores
     * `User-agent: *`, so that group repeats the private Disallow lines while that preset is on.
     */
    public function aiTrainingBlock(int $websiteId): string
    {
        $results = $this->aiBotResults($websiteId, true);
        $groups = ['# Nebula preset: AI training crawlers'];
        $privateLines = $this->config->isPrivateUrlsDisallowed($websiteId)
            ? $this->privateLines($this->filterParams($websiteId))
            : [];
        foreach ($this->aiCrawlers->byPurpose(AiCrawlers::PURPOSE_TRAINING) as $bot) {
            $allowed = $results[$bot['token']] === AiBotPolicy::ALLOW;
            $groups[] = implode("\n", array_merge(
                ["User-agent: {$bot['token']}", $allowed ? 'Allow: /' : 'Disallow: /'],
                $allowed ? $privateLines : []
            ));
        }
        $groups[] = 'User-agent: ' . AiCrawlers::USAGE_TRAINING_TOKEN . "\nDisallow: /";

        return implode("\n\n", $groups);
    }

    /**
     * Groups for the per bot overrides the training block doesn't already cover: a Disallow on a
     * search or user fetch bot, or on a training bot while the switch is off.
     */
    public function aiOverridesBlock(int $websiteId): string
    {
        $trainingBlocked = $this->config->isAiTrainingBlocked($websiteId);
        $results = $this->aiBotResults($websiteId);
        $groups = [];
        foreach ($this->aiCrawlers->all() as $bot) {
            $training = $bot['purpose'] === AiCrawlers::PURPOSE_TRAINING;
            if ($results[$bot['token']] === AiBotPolicy::DISALLOW && !($training && $trainingBlocked)) {
                $groups[] = "User-agent: {$bot['token']}\nDisallow: /";
            }
        }

        return $groups === [] ? '' : implode("\n\n", array_merge(['# Nebula preset: AI crawler overrides'], $groups));
    }

    /**
     * @param list<string> $filterParams query parameters of layered navigation, sorting and paging size
     */
    public function privateUrlsBlock(array $filterParams): string
    {
        return implode(
            "\n",
            array_merge(['# Nebula preset: checkout, account, search and filter URLs', 'User-agent: *'], $this->privateLines($filterParams))
        );
    }

    /**
     * @param list<string> $filterParams
     * @return list<string>
     */
    private function privateLines(array $filterParams): array
    {
        $lines = [];
        foreach (self::PRIVATE_PATHS as $path) {
            $lines[] = 'Disallow: ' . $path;
        }
        foreach ($filterParams as $param) {
            $lines[] = 'Disallow: /*?' . $param . '=';
            $lines[] = 'Disallow: /*&' . $param . '=';
        }

        return $lines;
    }
}
