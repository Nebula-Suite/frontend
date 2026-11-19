<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Api;

/**
 * One canonical URL a provider proposes for the current page. The manager prints the candidate with
 * the highest priority.
 */
final class CanonicalCandidate
{
    /** The built in providers: product, category, CMS and home. */
    public const PRIORITY_DEFAULT = 100;

    /** A module that knows better than the built in providers, such as a landing page or Pro. */
    public const PRIORITY_OVERRIDE = 200;

    public function __construct(
        public readonly string $url,
        public readonly int $priority = self::PRIORITY_DEFAULT
    ) {
    }
}
