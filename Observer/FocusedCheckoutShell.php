<?php

declare(strict_types=1);

namespace Nebula\Checkout\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Strips the site header/footer on the checkout page so the checkout renders as a
 * focused, distraction-free shell that owns its own minimal chrome.
 *
 * This is unconditional for every checkout skin: the storefront header/footer host
 * theme components (minicart, navigation, search, …) whose Alpine bindings are not
 * registered on the checkout page, so rendering them there throws a wall of
 * `@alpinejs/csp` "Undefined variable" pageerrors. The checkout provides its own
 * top bar (logo, back-to-shop) instead — see onepage.phtml. The per-skin `focused`
 * flag no longer gates this; it is reserved for optional focused-only extras.
 *
 * Runs on layout_generate_blocks_after (all blocks generated, before render) so
 * unsetElement() is safe: doing this in a block's _prepareLayout corrupts the
 * in-progress generation pass and drops the block.
 */
class FocusedCheckoutShell implements ObserverInterface
{
    private const HANDLE = 'checkout_index_index';
    /** Standard Magento/Hyvä chrome containers; removing a missing one is a no-op. */
    private const STRIP = ['header.container', 'footer-container', 'page.top'];

    public function execute(Observer $observer): void
    {
        /** @var \Magento\Framework\View\LayoutInterface|null $layout */
        $layout = $observer->getEvent()->getLayout();
        if (!$layout || !in_array(self::HANDLE, $layout->getUpdate()->getHandles(), true)) {
            return;
        }

        foreach (self::STRIP as $container) {
            $layout->unsetElement($container);
        }
    }
}
