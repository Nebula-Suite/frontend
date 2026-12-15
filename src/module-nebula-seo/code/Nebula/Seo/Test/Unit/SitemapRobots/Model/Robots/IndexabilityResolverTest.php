<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Robots;
use Nebula\Seo\SitemapRobots\Model\Robots\IndexabilityResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IndexabilityResolverTest extends TestCase
{
    private function resolver(?string $robots, string $coreDefault = 'INDEX,FOLLOW'): IndexabilityResolver
    {
        $seam = $this->createStub(Robots::class);
        $seam->method('resolve')->willReturn($robots);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($coreDefault);

        return new IndexabilityResolver($seam, $scopeConfig);
    }

    /**
     * @return array<string, array{?string, string, bool}>
     */
    public static function cases(): array
    {
        return [
            'index follow' => ['INDEX,FOLLOW', 'NOINDEX,FOLLOW', true],
            'index nofollow' => ['INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', true],
            'noindex follow' => ['NOINDEX,FOLLOW', 'INDEX,FOLLOW', false],
            'noindex nofollow' => ['NOINDEX,NOFOLLOW', 'INDEX,FOLLOW', false],
            'lowercase noindex' => ['noindex,follow', 'INDEX,FOLLOW', false],
            'no value, core default indexes' => [null, 'INDEX,FOLLOW', true],
            'no value, core default noindex' => [null, 'NOINDEX,FOLLOW', false],
        ];
    }

    #[DataProvider('cases')]
    public function testIsIndexable(?string $robots, string $coreDefault, bool $expected): void
    {
        $this->assertSame(
            $expected,
            $this->resolver($robots, $coreDefault)->isIndexable(Robots::ENTITY_PRODUCT, 10, 1)
        );
    }
}
