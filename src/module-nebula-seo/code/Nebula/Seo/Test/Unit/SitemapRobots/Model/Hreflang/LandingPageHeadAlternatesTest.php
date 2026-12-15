<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Hreflang;

use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Hreflang\LandingPageHeadAlternates;
use PHPUnit\Framework\TestCase;

class LandingPageHeadAlternatesTest extends TestCase
{
    /**
     * @param list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}> $alternates
     */
    private function head(array $alternates): LandingPageHeadAlternates
    {
        $provider = $this->createMock(Provider::class);
        $provider->expects(self::once())->method('getAlternates')
            ->with(Provider::ENTITY_LANDING_PAGE, 4, 2)
            ->willReturn($alternates);

        return new LandingPageHeadAlternates($provider);
    }

    public function testListsEveryAlternateAndXDefaultLast(): void
    {
        $links = $this->head([
            ['store_id' => 2, 'hreflang_code' => 'nl-nl', 'url' => 'https://shop/nl/zomer', 'is_x_default' => false],
            ['store_id' => 1, 'hreflang_code' => 'en-us', 'url' => 'https://shop/summer', 'is_x_default' => true],
        ])->for(4, 2);

        self::assertSame([
            'nl-nl' => 'https://shop/nl/zomer',
            'en-us' => 'https://shop/summer',
            'x-default' => 'https://shop/summer',
        ], $links);
    }

    public function testNoXDefaultWhenNoAlternateCarriesIt(): void
    {
        $links = $this->head([
            ['store_id' => 2, 'hreflang_code' => 'nl-nl', 'url' => 'https://shop/nl/zomer', 'is_x_default' => false],
            ['store_id' => 3, 'hreflang_code' => 'de-de', 'url' => 'https://shop/de/sommer', 'is_x_default' => false],
        ])->for(4, 2);

        self::assertArrayNotHasKey('x-default', $links);
        self::assertCount(2, $links);
    }

    public function testSingleLanguagePageHasNoAlternates(): void
    {
        $links = $this->head([
            ['store_id' => 2, 'hreflang_code' => 'nl-nl', 'url' => 'https://shop/nl/zomer', 'is_x_default' => true],
        ])->for(4, 2);

        self::assertSame([], $links);
    }
}
