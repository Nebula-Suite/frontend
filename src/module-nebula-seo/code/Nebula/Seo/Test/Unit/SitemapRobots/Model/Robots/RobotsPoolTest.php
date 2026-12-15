<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots;

use InvalidArgumentException;
use Nebula\Seo\SitemapRobots\Api\RobotsProviderInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsPool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RobotsPoolTest extends TestCase
{
    /**
     * The precedence docs/sitemap-robots.md documents, with the sortOrders etc/di.xml gives them.
     *
     * @param array<string, string|null> $values Provider name to the value it returns.
     */
    private function pool(array $values): RobotsPool
    {
        $entries = [
            'store_default' => ['override', 1000],
            'entity' => ['override', 20],
            'landing_page' => ['override', 10],
            'not_found' => ['restrict', 10],
            'search' => ['restrict', 20],
            'filter' => ['restrict', 30],
        ];
        $providers = [];
        foreach ($entries as $name => [$mode, $sortOrder]) {
            $provider = $this->createStub(RobotsProviderInterface::class);
            $provider->method('provide')->willReturn($values[$name] ?? null);
            $providers[$name] = ['provider' => $provider, 'mode' => $mode, 'sortOrder' => $sortOrder];
        }

        return new RobotsPool($providers);
    }

    /**
     * @return array<string, array{0: array<string, string|null>, 1: string|null}>
     */
    public static function precedence(): array
    {
        return [
            'nothing answers' => [[], null],
            'store default only' => [['store_default' => 'INDEX,FOLLOW'], 'INDEX,FOLLOW'],
            'entity beats store default' => [['store_default' => 'INDEX,FOLLOW', 'entity' => 'NOINDEX,NOFOLLOW'], 'NOINDEX,NOFOLLOW'],
            'landing page beats entity' => [['store_default' => 'NOINDEX,FOLLOW', 'entity' => 'NOINDEX,NOFOLLOW', 'landing_page' => 'INDEX,FOLLOW'], 'INDEX,FOLLOW'],
            'search tightens the store default' => [['store_default' => 'INDEX,FOLLOW', 'search' => 'NOINDEX,FOLLOW'], 'NOINDEX,FOLLOW'],
            'search keeps a stricter override' => [['store_default' => 'INDEX,NOFOLLOW', 'search' => 'NOINDEX,FOLLOW'], 'NOINDEX,NOFOLLOW'],
            'restrict cannot loosen' => [['entity' => 'NOINDEX,NOFOLLOW', 'filter' => 'INDEX,FOLLOW'], 'NOINDEX,NOFOLLOW'],
            '404 adds noindex only' => [['store_default' => 'INDEX,FOLLOW', 'not_found' => 'NOINDEX'], 'NOINDEX,FOLLOW'],
            'restricts stack' => [['store_default' => 'INDEX,FOLLOW', 'search' => 'NOINDEX', 'filter' => 'NOFOLLOW'], 'NOINDEX,NOFOLLOW'],
            'restrict with no override starts from INDEX,FOLLOW' => [['filter' => 'NOINDEX,FOLLOW'], 'NOINDEX,FOLLOW'],
        ];
    }

    /**
     * @param array<string, string|null> $values
     */
    #[DataProvider('precedence')]
    public function testPrecedence(array $values, ?string $expected): void
    {
        $this->assertSame($expected, $this->pool($values)->resolveContext(new RobotsContext(1)));
    }

    public function testEntityResolvePassesTheEntityContext(): void
    {
        $seen = null;
        $provider = $this->createStub(RobotsProviderInterface::class);
        $provider->method('provide')->willReturnCallback(static function (RobotsContext $context) use (&$seen) {
            $seen = $context;

            return 'NOINDEX,FOLLOW';
        });

        $pool = new RobotsPool(['entity' => ['provider' => $provider, 'mode' => RobotsPool::MODE_OVERRIDE]]);

        $this->assertSame('NOINDEX,FOLLOW', $pool->resolve('product', 5, 3));
        $this->assertSame([3, 'product', 5, ''], [$seen->storeId, $seen->entityType, $seen->entityId, $seen->fullActionName]);
    }

    public function testStricterNormalisesCaseAndSpacing(): void
    {
        $this->assertSame('NOINDEX,FOLLOW', RobotsPool::stricter('index, follow', ' noindex '));
        $this->assertSame('INDEX,FOLLOW', RobotsPool::stricter('INDEX,FOLLOW', ''));
    }

    public function testRejectsUnknownMode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RobotsPool(['x' => ['provider' => $this->createStub(RobotsProviderInterface::class), 'mode' => 'merge']]);
    }

    public function testRejectsNonProviders(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RobotsPool(['x' => ['provider' => new \stdClass(), 'mode' => RobotsPool::MODE_OVERRIDE]]);
    }
}
