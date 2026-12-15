<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Model;

use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\Seo\Canonical\Api\CanonicalCandidate;
use Nebula\Seo\Canonical\Api\CanonicalProviderInterface;
use Nebula\Seo\Canonical\Model\CanonicalManager;
use PHPUnit\Framework\TestCase;

class CanonicalManagerTest extends TestCase
{
    private function provider(?CanonicalCandidate $candidate): CanonicalProviderInterface
    {
        $provider = $this->createStub(CanonicalProviderInterface::class);
        $provider->method('getCandidate')->willReturn($candidate);

        return $provider;
    }

    /**
     * @return list<string> The URLs written as canonical assets.
     */
    private function written(CanonicalManager $manager): array
    {
        $urls = [];
        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('addRemotePageAsset')->willReturnCallback(
            function (string $url, string $type) use (&$urls, $pageConfig, $manager) {
                $this->assertSame('canonical', $type);
                $this->assertTrue($manager->isWriting());
                $urls[] = $url;

                return $pageConfig;
            }
        );
        $manager->apply($pageConfig);

        return $urls;
    }

    public function testHighestPriorityWins(): void
    {
        $manager = new CanonicalManager([
            'default' => $this->provider(new CanonicalCandidate('https://shop.test/a', 100)),
            'override' => $this->provider(new CanonicalCandidate('https://shop.test/b', 200)),
        ]);

        $this->assertSame(['https://shop.test/b'], $this->written($manager));
    }

    public function testTieGoesToTheFirstRegisteredProvider(): void
    {
        $manager = new CanonicalManager([
            'first' => $this->provider(new CanonicalCandidate('https://shop.test/a')),
            'second' => $this->provider(new CanonicalCandidate('https://shop.test/b')),
        ]);

        $this->assertSame(['https://shop.test/a'], $this->written($manager));
    }

    public function testProvidersThatDoNotHandleThePageAreSkipped(): void
    {
        $manager = new CanonicalManager([
            'none' => $this->provider(null),
            'empty' => $this->provider(new CanonicalCandidate('')),
            'one' => $this->provider(new CanonicalCandidate('https://shop.test/a')),
        ]);

        $this->assertSame(['https://shop.test/a'], $this->written($manager));
    }

    public function testAnOfferedAssetBeatsTheBuiltInsAndStillPrintsOnce(): void
    {
        $manager = new CanonicalManager([
            'product' => $this->provider(new CanonicalCandidate('https://shop.test/p')),
        ]);
        $manager->offer('https://shop.test/nl/p');
        $manager->offer('https://shop.test/core/p', CanonicalCandidate::PRIORITY_DEFAULT);

        $this->assertSame(['https://shop.test/nl/p'], $this->written($manager));
    }

    public function testNothingIsWrittenWithoutACandidate(): void
    {
        $this->assertSame([], $this->written(new CanonicalManager(['none' => $this->provider(null)])));
    }

    public function testApplyWritesOncePerRequest(): void
    {
        $manager = new CanonicalManager(['one' => $this->provider(new CanonicalCandidate('https://shop.test/a'))]);
        $pageConfig = $this->createMock(PageConfig::class);
        $pageConfig->expects($this->once())->method('addRemotePageAsset');

        $manager->apply($pageConfig);
        $manager->apply($pageConfig);
        $this->assertFalse($manager->isWriting());
    }
}
