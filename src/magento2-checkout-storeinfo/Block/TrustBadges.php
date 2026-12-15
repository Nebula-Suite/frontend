<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\ScopeInterface;
use Siteation\IconsPayment\ViewModel\PaymentIcons;
use Siteation\IconsPayment\ViewModel\PaymentIconsFlat;
use Siteation\IconsPayment\ViewModel\PaymentIconsMono;
use Siteation\StoreInfoPayments\ViewModel\StorePayments;

/**
 * Trust & security badges for the checkout `checkout.trust` zone (above the pay
 * button): the store's accepted payment marks + a secure-checkout seal.
 *
 * Data comes from Siteation StoreInfo Payments (`getPaymentMethods()` — the store's
 * active gateways, merchant-filtered); icons come from the framework-agnostic
 * `siteation/magento2-icons-payment`, so this renders with NO Hyvä dependency. The
 * merchant picks the icon style (default / flat / mono) in store config.
 */
class TrustBadges extends Template
{
    private const XML_PATH_ICON_STYLE = 'nebula_checkout/marketing/badge_icon_style';

    /** @param array<string, mixed> $data */
    public function __construct(
        Context $context,
        private readonly StorePayments $storePayments,
        private readonly PaymentIcons $defaultIcons,
        private readonly PaymentIconsFlat $flatIcons,
        private readonly PaymentIconsMono $monoIcons,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Icon codes for the store's accepted payment methods (may be empty).
     *
     * @return string[]
     */
    public function getPaymentCodes(): array
    {
        return $this->storePayments->getPaymentMethods();
    }

    /** Inline SVG for a payment code in the configured style, or '' if no such icon. */
    public function renderIconHtml(string $code): string
    {
        $style = (string) $this->_scopeConfig->getValue(
            self::XML_PATH_ICON_STYLE,
            ScopeInterface::SCOPE_STORE
        ) ?: 'default';

        $icons = match ($style) {
            'flat' => $this->flatIcons,
            'mono' => $this->monoIcons,
            default => $this->defaultIcons,
        };

        return $icons->renderHtml($code, 'c-mark-logo-svg', 40, 26, ['title' => $this->getPaymentLabel($code)]);
    }

    /**
     * Human-readable payment method name for a payment code; unknown codes are humanised.
     *
     * @param string $code
     * @return string
     */
    public function getPaymentLabel(string $code): string
    {
        $labels = [
            'banktransfer' => __('Bank transfer'),
            'cash-on-delivery' => __('Cash on delivery'),
            'creditcard' => __('Credit card'),
            'direct-debit' => __('Direct debit'),
            'giftcard' => __('Gift card'),
            'sepa' => __('SEPA direct debit'),
            'ideal-wero' => 'iDEAL | Wero',
            'abn-b2b-afterpay' => 'ABN AMRO B2B Afterpay',
            'amazonpay' => 'Amazon Pay',
            'applepay' => 'Apple Pay',
            'googlepay' => 'Google Pay',
            'wechatpay' => 'WeChat Pay',
            'przelewy-24' => 'Przelewy24',
            'przelewy24' => 'Przelewy24',
            'in-3' => 'in3',
            'ideal' => 'iDEAL',
            'kbc' => 'KBC',
            'eps' => 'EPS',
            'vpay' => 'V PAY',
            'paypal' => 'PayPal',
            'paysafecard' => 'paysafecard',
            'mybank' => 'MyBank',
            'amex' => 'American Express',
            'bancontact' => 'Bancontact',
            'belfius' => 'Belfius',
        ];

        return (string) ($labels[$code] ?? ucfirst(str_replace('-', ' ', $code)));
    }
}
