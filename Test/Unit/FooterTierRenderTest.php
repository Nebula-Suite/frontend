<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Nebula\StorefrontCore\Test\Unit\Support\TierRendering;
use PHPUnit\Framework\TestCase;

/**
 * The footer variants on both tiers: mega ships with Nebula_StorefrontPro, so without it a stored
 * `mega` choice resolves to the Free default and no Pro file is read.
 */
final class FooterTierRenderTest extends TestCase
{
    use TierRendering;

    public function testStoredMegaResolvesToTheTierTemplate(): void
    {
        $themeConfig = $this->tierThemeConfig(['nebula_storefront/components/footer_variant' => 'mega']);
        $variant = $themeConfig->footerVariant();

        $this->assertSame($this->tierExpect('simple', 'mega'), $variant);
        $this->assertSame(
            $this->tierExpect(
                'Magento_Theme::variants/footer/simple.phtml',
                'Nebula_StorefrontPro::variants/footer/mega.phtml'
            ),
            $themeConfig->variantTemplate('footer', $variant)
        );
    }

    public function testOnlyTheProTierOffersMega(): void
    {
        $keys = $this->tierVariantRegistry()->keys('footer');

        $this->assertSame(self::isProTier(), in_array('mega', $keys, true));
        $this->assertContains('columns', $keys);
    }
}
