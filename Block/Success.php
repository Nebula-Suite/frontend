<?php

declare(strict_types=1);

namespace Nebula\Checkout\Block;

use Magento\Checkout\Block\Onepage\Success as CoreSuccess;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Nebula\Checkout\Model\Config as CheckoutConfig;
use Nebula\Checkout\Model\SkinPool;

/**
 * Order-success page block — the checkout-owned "classy" success page.
 *
 * Extends the core Onepage\Success (so getContinueUrl / getAdditionalInfoHtml /
 * getRealOrderId / getCanViewOrder / getViewOrderUrl still work) and adds the last
 * order for a designed overview (items, totals, delivery, email).
 *
 * Configurable (nebula_checkout/success/active): when on, renders the native
 * template styled with the checkout tokens + active skin; when off, delegates to
 * the theme's default success template so the store keeps its own look.
 */
class Success extends CoreSuccess
{
    private const THEME_TEMPLATE = 'Magento_Checkout::success.phtml';

    /** @param array<string, mixed> $data */
    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        OrderConfig $orderConfig,
        HttpContext $httpContext,
        private readonly CheckoutConfig $config,
        private readonly SkinPool $skinPool,
        array $data = []
    ) {
        parent::__construct($context, $checkoutSession, $orderConfig, $httpContext, $data);
    }

    /**
     * The native designed template when enabled, else the theme's default template
     * (resolved via theme fallback), so the success page is a store-config choice.
     */
    public function getTemplate(): string
    {
        return $this->config->isNativeSuccess() ? parent::getTemplate() : self::THEME_TEMPLATE;
    }

    /**
     * Load the checkout token contract + active skin CSS on the native page, so it
     * matches the checkout the shopper just came from. Skipped in theme mode.
     */
    protected function _prepareLayout(): self
    {
        if ($this->config->isNativeSuccess()) {
            $this->pageConfig->addPageAsset('Nebula_Checkout::css/tokens.css');
            $this->pageConfig->addPageAsset('Nebula_Checkout::css/checkout.css');

            $skin = $this->skinPool->get($this->config->getSkin());
            if ($skin && !empty($skin['css'])) {
                $this->pageConfig->addPageAsset((string) $skin['css']);
            }
        }

        return parent::_prepareLayout();
    }

    /** The placed order, or null when the success page is reached without one. */
    public function getOrder(): ?Order
    {
        /** @var Order $order */
        $order = $this->_checkoutSession->getLastRealOrder();

        return $order->getId() ? $order : null;
    }
}
