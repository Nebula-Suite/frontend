<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Plugin;

use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\Seo\Canonical\Model\CanonicalManager;
use Nebula\Seo\Canonical\Plugin\CollectCanonicalAsset;
use PHPUnit\Framework\TestCase;

class CollectCanonicalAssetTest extends TestCase
{
    public function testACanonicalFromAnotherModuleBecomesACandidate(): void
    {
        $manager = $this->createMock(CanonicalManager::class);
        $manager->method('isWriting')->willReturn(false);
        $manager->expects($this->once())->method('offer')->with('https://shop.test/nl/p');

        $proceeded = false;
        $proceed = function () use (&$proceeded): void {
            $proceeded = true;
        };

        (new CollectCanonicalAsset($manager))
            ->aroundAddRemotePageAsset($this->createStub(PageConfig::class), $proceed, 'https://shop.test/nl/p', 'canonical');

        $this->assertFalse($proceeded);
    }

    public function testOtherAssetsAndTheManagersOwnWritePassThrough(): void
    {
        $manager = $this->createMock(CanonicalManager::class);
        $manager->method('isWriting')->willReturn(true);
        $manager->expects($this->never())->method('offer');

        $calls = 0;
        $proceed = function () use (&$calls) {
            $calls++;

            return $this->createStub(PageConfig::class);
        };

        $plugin = new CollectCanonicalAsset($manager);
        $subject = $this->createStub(PageConfig::class);
        $plugin->aroundAddRemotePageAsset($subject, $proceed, 'https://shop.test/alt', 'nebula_hreflang_nl');
        $plugin->aroundAddRemotePageAsset($subject, $proceed, 'https://shop.test/p', 'canonical');

        $this->assertSame(2, $calls);
    }
}
