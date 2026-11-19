<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\MageOs;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Canonical\Model\Hreflang\ProHreflang;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Plugin\MageOs\YieldToNebulaHreflang;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class YieldToNebulaHreflangTest extends TestCase
{
    /** @var list<int> */
    private array $askedStores = [];

    /**
     * @param list<int> $nebulaStores Store views with Nebula Sitemap & Robots on.
     * @param list<int> $proStores Store views with Pro hreflang active.
     * @return YieldToNebulaHreflang
     */
    private function plugin(array $nebulaStores, array $proStores = []): YieldToNebulaHreflang
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnCallback(function (?int $storeId) use ($nebulaStores): bool {
            $this->askedStores[] = (int) $storeId;

            return in_array($storeId, $nebulaStores, true);
        });
        $pro = $this->createStub(ProHreflang::class);
        $pro->method('isActive')->willReturnCallback(
            static fn (int $storeId): bool => in_array($storeId, $proStores, true)
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(function ($code = null): StoreInterface {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($code === null ? '1' : ($code === 'nl' ? '2' : (string) $code));

            return $store;
        });

        return new YieldToNebulaHreflang($config, $pro, $storeManager);
    }

    /**
     * @return array<string, array{0: list<int>, 1: list<int>, 2: bool, 3: int|string|null, 4: bool}>
     */
    public static function headCases(): array
    {
        return [
            'nebula on, current store' => [[1], [], true, null, false],
            'nebula on, other store' => [[1], [], true, 2, true],
            'nebula on, store code' => [[2], [], true, 'nl', false],
            'pro active only' => [[], [1], true, null, false],
            'nebula off' => [[], [], true, null, true],
            'mageos already off' => [[], [], false, null, false],
        ];
    }

    /**
     * @param list<int> $nebulaStores
     * @param list<int> $proStores
     */
    #[DataProvider('headCases')]
    public function testHeadHreflang(array $nebulaStores, array $proStores, bool $mageOs, int|string|null $storeId, bool $expected): void
    {
        $result = $this->plugin($nebulaStores, $proStores)
            ->afterIsHreflangEnabled(new \stdClass(), $mageOs, $storeId);

        self::assertSame($expected, $result);
    }

    public function testSitemapGeneratorYieldsPerStore(): void
    {
        $plugin = $this->plugin([1]);

        self::assertFalse($plugin->afterIsSitemapGeneratorEnabled(new \stdClass(), true, 1));
        self::assertTrue($plugin->afterIsSitemapGeneratorEnabled(new \stdClass(), true, 2));
        self::assertSame([1, 2], $this->askedStores);
    }

    public function testSitemapGeneratorStaysOffWhenMageOsChoseCore(): void
    {
        self::assertFalse($this->plugin([])->afterIsSitemapGeneratorEnabled(new \stdClass(), false, 1));
    }
}
