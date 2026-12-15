<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Config\Source\BannerLayout;
use Nebula\CookieConsent\Model\Config\Source\BannerPosition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigBannerTest extends TestCase
{
    /**
     * @return array<string, array{string|null, string}>
     */
    public static function layouts(): array
    {
        return [
            'unset is the bar' => [null, 'bar'],
            'bar' => ['bar', 'bar'],
            'box' => ['box', 'box'],
            'corner' => ['corner', 'corner'],
            'unknown falls back' => ['modal', 'bar'],
            'case matters' => ['BOX', 'bar'],
        ];
    }

    #[DataProvider('layouts')]
    public function testLayoutIsWhitelisted(?string $stored, string $expected): void
    {
        self::assertSame($expected, (new Config($this->scopeConfig($stored)))->getBannerLayout());
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function positions(): array
    {
        return [
            'unset is the bottom' => [null, 'bottom'],
            'top' => ['top', 'top'],
            'bottom-end' => ['bottom-end', 'bottom-end'],
            'top-start' => ['top-start', 'top-start'],
            'unknown falls back' => ['left', 'bottom'],
            'markup is dropped' => ['"><script>', 'bottom'],
        ];
    }

    #[DataProvider('positions')]
    public function testPositionIsWhitelisted(?string $stored, string $expected): void
    {
        self::assertSame($expected, (new Config($this->scopeConfig($stored)))->getBannerPosition());
    }

    public function testSourceModelsOfferEveryAcceptedValue(): void
    {
        $layouts = array_column((new BannerLayout())->toOptionArray(), 'value');
        $positions = array_column((new BannerPosition())->toOptionArray(), 'value');

        foreach ($layouts as $layout) {
            self::assertSame($layout, (new Config($this->scopeConfig($layout)))->getBannerLayout());
        }
        foreach ($positions as $position) {
            self::assertSame($position, (new Config($this->scopeConfig($position)))->getBannerPosition());
        }
        self::assertCount(3, $layouts);
        self::assertCount(6, $positions);
    }

    private function scopeConfig(?string $stored): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        return $scopeConfig;
    }
}
