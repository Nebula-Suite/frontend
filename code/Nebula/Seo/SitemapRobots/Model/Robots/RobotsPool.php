<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use InvalidArgumentException;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;

/**
 * The one robots resolver: every robots source is a provider in this pool (etc/di.xml).
 *
 * Override providers run in sortOrder and the first non-null value wins. Restrict providers then
 * add their directives: NOINDEX replaces INDEX and NOFOLLOW replaces FOLLOW, never the other way.
 * docs/sitemap-robots.md lists the precedence and Test/Unit/SitemapRobots/Model/Robots/RobotsPoolTest
 * pins it.
 */
class RobotsPool implements RobotsMetaResolverInterface
{
    public const MODE_OVERRIDE = 'override';
    public const MODE_RESTRICT = 'restrict';

    /** @var list<RobotsProviderInterface> */
    private array $overrides = [];

    /** @var list<RobotsProviderInterface> */
    private array $restricts = [];

    /**
     * @param array<string, array{provider: RobotsProviderInterface, mode: string, sortOrder?: int|string}> $providers
     */
    public function __construct(array $providers = [])
    {
        uasort($providers, static fn (array $a, array $b): int
            => (int) ($a['sortOrder'] ?? 0) <=> (int) ($b['sortOrder'] ?? 0));

        foreach ($providers as $name => $entry) {
            if (!$entry['provider'] instanceof RobotsProviderInterface) {
                throw new InvalidArgumentException(
                    sprintf('Robots provider "%s" must implement %s', $name, RobotsProviderInterface::class)
                );
            }
            match ($entry['mode']) {
                self::MODE_OVERRIDE => $this->overrides[] = $entry['provider'],
                self::MODE_RESTRICT => $this->restricts[] = $entry['provider'],
                default => throw new InvalidArgumentException(
                    sprintf('Robots provider "%s" has unknown mode "%s"', $name, $entry['mode'])
                ),
            };
        }
    }

    public function resolve(string $entityType, int $entityId, int $storeId): ?string
    {
        return $this->resolveContext(new RobotsContext($storeId, $entityType, $entityId));
    }

    /**
     * The robots value for the page, or null when no provider has one.
     */
    public function resolveContext(RobotsContext $context): ?string
    {
        $value = null;
        foreach ($this->overrides as $provider) {
            $value = $provider->provide($context);
            if ($value !== null) {
                break;
            }
        }

        foreach ($this->restricts as $provider) {
            $restrict = $provider->provide($context);
            if ($restrict !== null) {
                $value = self::stricter($value ?? 'INDEX,FOLLOW', $restrict);
            }
        }

        return $value;
    }

    /**
     * $base with every NOINDEX or NOFOLLOW from $restrict applied.
     */
    public static function stricter(string $base, string $restrict): string
    {
        $directives = self::directives($base);
        $restrictions = self::directives($restrict);

        $noindex = in_array('NOINDEX', $directives, true) || in_array('NOINDEX', $restrictions, true);
        $nofollow = in_array('NOFOLLOW', $directives, true) || in_array('NOFOLLOW', $restrictions, true);

        return ($noindex ? 'NOINDEX' : 'INDEX') . ',' . ($nofollow ? 'NOFOLLOW' : 'FOLLOW');
    }

    /**
     * @return list<string>
     */
    private static function directives(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $part): string => strtoupper(trim($part)),
            explode(',', $value)
        )));
    }
}
