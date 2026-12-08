<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Nebula\StorefrontCore\Model\Skin\Registry as SkinRegistry;
use Nebula\StorefrontCore\Model\Variant\Registry as VariantRegistry;
use Nebula\StorefrontCore\ViewModel\ThemeConfig;

/**
 * Hide Header Utility Row defaults to off: existing Stacked headers keep the utility row.
 */
final class ThemeConfigHeaderHideUtilityTest extends TestCase
{
    public function testReadsTheFlagAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula_storefront/components/header_hide_utility', ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        $this->assertTrue($this->themeConfig($scopeConfig)->headerHideUtility());
    }

    public function testIsOffWhenUnset(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(false);

        $this->assertFalse($this->themeConfig($scopeConfig)->headerHideUtility());
    }

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @return ThemeConfig
     */
    private function themeConfig(ScopeConfigInterface $scopeConfig): ThemeConfig
    {
        return new ThemeConfig(
            $scopeConfig,
            $this->createStub(VariantRegistry::class),
            $this->createStub(SkinRegistry::class)
        );
    }
}
