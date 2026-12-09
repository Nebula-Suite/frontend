<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Nebula\StorefrontCore\Test\Unit\Support\TierRendering;
use PHPUnit\Framework\TestCase;

/**
 * The product page highlights, profile, band, category eyebrow and key facts are Pro.
 * Free leaves them out of both of its layout paths (theme XML and the
 * generated Nebula Storefront layout JSON) and answers the heading seam with its own null provider, so no Pro class is
 * needed to render the product page.
 */
final class PdpMerchandisingTierTest extends TestCase
{
    use TierRendering;

    private const PRO_HEADING = 'Nebula\StorefrontPro\Model\Product\HeadingProvider';

    /** Arguments and block names that only nft-pro's layout binds. */
    private const PRO_LAYOUT = [
        'pdp_band',
        'product.info.highlights',
        'nft.product.profile',
        'nft.product.pdp_band',
        'StorefrontPro',
    ];

    public function testTheJsonLayoutLeavesTheProPanelsOut(): void
    {
        $json = (string) file_get_contents(dirname(__DIR__, 2) . '/view/frontend/nft-layout/catalog_product_view.json');

        foreach (self::PRO_LAYOUT as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }
    }

    public function testTheThemeXmlLeavesTheProPanelsOut(): void
    {
        $xml = (string) file_get_contents(
            dirname(__DIR__, 3) . '/magento2-theme-storefront/Magento_Catalog/layout/catalog_product_view.xml'
        );

        $this->assertStringContainsString('name="product.info"', $xml);
        foreach (self::PRO_LAYOUT as $needle) {
            $this->assertStringNotContainsString($needle, $xml);
        }
    }

    public function testTheProHeadingProviderExistsOnlyInTheProTier(): void
    {
        $this->assertSame($this->tierExpect('free', 'pro'), class_exists(self::PRO_HEADING) ? 'pro' : 'free');
    }
}
