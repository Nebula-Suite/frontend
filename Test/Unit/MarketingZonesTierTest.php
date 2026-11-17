<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;

/**
 * The checkout marketing blocks are Pro and ship with nebula/magento2-checkout-marketing
 * (Siteation/nebula-frontend#1335). Free keeps the four zone containers, empty, and binds no
 * marketing view model, so the checkout renders its Free default with no Pro class loaded.
 */
final class MarketingZonesTierTest extends TestCase
{
    private const ZONES = ['checkout.banner', 'checkout.trust', 'checkout.aside.extra', 'checkout.footer'];

    private const PRO_VIEW_MODEL = 'Nebula\CheckoutMarketing\ViewModel\Marketing';

    public function testTheZonesAreDeclaredEmpty(): void
    {
        $layout = $this->layout();

        foreach (self::ZONES as $zone) {
            $containers = $layout->xpath('//container[@name="' . $zone . '"]') ?: [];
            $this->assertCount(1, $containers, $zone);
            $this->assertSame(0, $containers[0]->count(), $zone . ' has children in the Free layout');
        }
    }

    public function testTheFreeLayoutBindsNoMarketingViewModel(): void
    {
        $this->assertSame([], $this->layout()->xpath('//argument[@name="marketing"]') ?: []);
        $this->assertFalse(class_exists('Nebula\Checkout\ViewModel\Marketing'));
    }

    public function testTheProViewModelLoadsOnlyWithTheProPackage(): void
    {
        $this->assertSame(
            InstalledVersions::isInstalled('nebula/magento2-checkout-marketing'),
            class_exists(self::PRO_VIEW_MODEL)
        );
    }

    /**
     * The checkout page layout this package ships.
     *
     * @return \SimpleXMLElement
     */
    private function layout(): \SimpleXMLElement
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/view/frontend/layout/checkout_index_index.xml');
        $this->assertNotFalse($xml);

        return $xml;
    }
}
