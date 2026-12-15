<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Resolver;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\PageTypeDefaultResolver;
use PHPUnit\Framework\TestCase;

class PageTypeDefaultResolverTest extends TestCase
{
    /**
     * @param array<string, string|null> $values Config path => value, read in store scope 3.
     */
    private function resolver(array $values): PageTypeDefaultResolver
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, $storeId) =>
                $scope === ScopeInterface::SCOPE_STORE && $storeId === 3 ? ($values[$path] ?? null) : 'WRONG_SCOPE'
        );

        return new PageTypeDefaultResolver(new Config($scopeConfig));
    }

    public function testEachPageTypeReadsItsOwnSetting(): void
    {
        $resolver = $this->resolver([
            'nebula_sitemap_robots/robots_meta/product' => 'INDEX,NOFOLLOW',
            'nebula_sitemap_robots/robots_meta/category' => 'NOINDEX,FOLLOW',
            'nebula_sitemap_robots/robots_meta/cms_page' => 'NOINDEX,NOFOLLOW',
        ]);

        $this->assertSame('INDEX,NOFOLLOW', $resolver->resolve(Resolver::ENTITY_PRODUCT, 10, 3));
        $this->assertSame('NOINDEX,FOLLOW', $resolver->resolve(Resolver::ENTITY_CATEGORY, 10, 3));
        $this->assertSame('NOINDEX,NOFOLLOW', $resolver->resolve(Resolver::ENTITY_CMS_PAGE, 10, 3));
    }

    public function testEmptyOrUnknownKeepsTheStoreDefault(): void
    {
        $resolver = $this->resolver(['nebula_sitemap_robots/robots_meta/category' => '']);

        $this->assertNull($resolver->resolve(Resolver::ENTITY_CATEGORY, 10, 3));
        $this->assertNull($resolver->resolve(Resolver::ENTITY_PRODUCT, 10, 3));
        $this->assertNull($resolver->resolve('landing_page', 10, 3));
    }
}
