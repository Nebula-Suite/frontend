<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Robots;

use Magento\Robots\Model\Robots;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\Presets;
use Nebula\Seo\SitemapRobots\Plugin\Robots\AppendPresets;
use PHPUnit\Framework\TestCase;

class AppendPresetsTest extends TestCase
{
    public function testComposesForTheCurrentWebsite(): void
    {
        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willReturn($website);

        $presets = $this->createMock(Presets::class);
        $presets->expects(self::once())->method('compose')->with('User-agent: *', 2)->willReturn('composed');

        $plugin = new AppendPresets($presets, $storeManager);

        self::assertSame('composed', $plugin->afterGetData($this->createStub(Robots::class), 'User-agent: *'));
    }

    public function testANullCoreValueIsAnEmptyBase(): void
    {
        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willReturn($website);

        $presets = $this->createMock(Presets::class);
        $presets->expects(self::once())->method('compose')->with('', 1)->willReturn('');

        (new AppendPresets($presets, $storeManager))->afterGetData($this->createStub(Robots::class), null);
    }
}
