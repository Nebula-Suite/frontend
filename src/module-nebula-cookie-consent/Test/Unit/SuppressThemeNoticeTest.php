<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Cookie\Block\Html\Notices;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Plugin\SuppressThemeNotice;
use PHPUnit\Framework\TestCase;

class SuppressThemeNoticeTest extends TestCase
{
    private function plugin(bool $enabled): SuppressThemeNotice
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);

        return new SuppressThemeNotice(new Config($scopeConfig));
    }

    public function testModuleOnRendersNoThemeNotice(): void
    {
        $notices = $this->createStub(Notices::class);

        self::assertSame('', $this->plugin(true)->afterToHtml($notices, '<div data-nft-cookie-notice></div>'));
    }

    public function testModuleOffKeepsThemeNoticeUntouched(): void
    {
        $notices = $this->createStub(Notices::class);
        $html = '<div data-nft-cookie-notice hidden></div>';

        self::assertSame($html, $this->plugin(false)->afterToHtml($notices, $html));
    }
}
