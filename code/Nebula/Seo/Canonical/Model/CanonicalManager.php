<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model;

use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\Seo\Canonical\Api\CanonicalCandidate;
use Nebula\Seo\Canonical\Api\CanonicalProviderInterface;

/**
 * Collects canonical candidates and writes exactly one canonical page asset per page.
 *
 * Candidates come from the registered providers and from any canonical asset another module adds
 * to the page config (core, Nebula Canonical & Hreflang), which Plugin\CollectCanonicalAsset turns
 * into a candidate instead of a second tag. The highest priority wins; on a tie the earlier
 * candidate wins, providers first in their registered order.
 */
class CanonicalManager
{
    public const CONTENT_TYPE = 'canonical';

    /** @var list<CanonicalCandidate> */
    private array $offered = [];

    private bool $writing = false;

    private bool $applied = false;

    /**
     * @param array<string, CanonicalProviderInterface> $providers
     */
    public function __construct(private readonly array $providers = [])
    {
    }

    /**
     * Adds a candidate from outside the provider pool.
     */
    public function offer(string $url, int $priority = CanonicalCandidate::PRIORITY_OVERRIDE): void
    {
        if ($url !== '') {
            $this->offered[] = new CanonicalCandidate($url, $priority);
        }
    }

    /**
     * True while apply() writes the winning asset, so the page config plugin lets that one through.
     */
    public function isWriting(): bool
    {
        return $this->writing;
    }

    /**
     * Writes the winning canonical to the page config, once per request.
     */
    public function apply(PageConfig $pageConfig): void
    {
        if ($this->applied) {
            return;
        }
        $this->applied = true;

        $candidates = [];
        foreach ($this->providers as $provider) {
            $candidate = $provider->getCandidate();
            if ($candidate !== null && $candidate->url !== '') {
                $candidates[] = $candidate;
            }
        }

        $winner = self::pick(array_merge($candidates, $this->offered));
        if ($winner === null) {
            return;
        }

        $this->writing = true;
        try {
            $pageConfig->addRemotePageAsset(
                $winner->url,
                self::CONTENT_TYPE,
                ['attributes' => ['rel' => 'canonical']]
            );
        } finally {
            $this->writing = false;
        }
    }

    /**
     * @param list<CanonicalCandidate> $candidates In the order they were collected.
     */
    public static function pick(array $candidates): ?CanonicalCandidate
    {
        $winner = null;
        foreach ($candidates as $candidate) {
            if ($winner === null || $candidate->priority > $winner->priority) {
                $winner = $candidate;
            }
        }

        return $winner;
    }
}
