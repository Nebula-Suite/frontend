<?php

declare(strict_types=1);

namespace Nebula\Checkout\Controller\Checkout;

use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Checkout\Api\V1\CheckoutRedirectResolverInterface;
use Nebula\Checkout\Model\Checkout\ReCaptchaValidator;
use Nebula\Checkout\Model\Checkout\SavedAddressValidator;
use Psr\Log\LoggerInterface;

/**
 * Save payment + place the order.
 *
 * POST the chosen payment method (+ any method-specific additional_data), an
 * optional distinct billing address and any accepted agreement ids; wraps the
 * native PaymentInformationManagement::savePaymentInformationAndPlaceOrder,
 * which validates, places the order and returns its id. Same-origin + form_key;
 * the quote comes from the checkout session.
 *
 * The payment method is handled generically (setMethod + setAdditionalData) so
 * any gateway that plugs into Magento's payment config works with no per-method
 * code here. After the order is placed the post-placeOrder redirect is resolved
 * so redirect-based gateways work: an injected redirect resolver wins first (for
 * PSPs whose target is dynamic per order, e.g. Mollie's paymentToken), else the
 * gateway's own `order_place_redirect_url` config, else a `method_code → route`
 * map (di.xml defaults + an admin textarea for custom gateways), else the native
 * success page.
 *
 * @param CheckoutRedirectResolverInterface[] $redirectResolvers dynamic-target resolvers
 * @param array<string,string> $redirectMap method_code => redirect route path
 */
class PaymentInformation implements HttpPostActionInterface
{
    /** Admin textarea: `method_code=route/path` per line (see etc/adminhtml/system.xml). */
    private const REDIRECT_MAP_CONFIG_PATH = 'nebula_checkout/payment/gateway_redirect_map';

    /**
     * @param CheckoutRedirectResolverInterface[] $redirectResolvers dynamic-target resolvers
     * @param array<string, string> $redirectMap method_code => redirect route path
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly PaymentInformationManagementInterface $paymentInformationManagement,
        private readonly PaymentInterfaceFactory $paymentFactory,
        private readonly AddressInterfaceFactory $addressFactory,
        private readonly SavedAddressValidator $addressValidator,
        private readonly UrlInterface $url,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ReCaptchaValidator $reCaptchaValidator,
        private readonly LoggerInterface $logger,
        private readonly array $redirectResolvers = [],
        private readonly array $redirectMap = []
    ) {
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $quote = $this->checkoutSession->getQuote();

        if (!$quote->getItemsCount()) {
            return $result->setData(['success' => false, 'cart_empty' => true, 'error' => __('Your cart is empty.')]);
        }

        $methodCode = (string) $this->request->getParam('method');
        if ($methodCode === '') {
            return $result->setData(['success' => false, 'error' => __('Please select a payment method.')]);
        }

        // reCAPTCHA (Magento_ReCaptchaCheckout) — no-op unless enabled for place_order.
        if (!$this->reCaptchaValidator->isValid()) {
            return $result->setData([
                'success' => false,
                'error' => __('reCAPTCHA verification failed. Please try again.'),
            ]);
        }

        try {
            $payment = $this->buildPayment($methodCode);
            $billing = $this->buildBillingAddress($quote);
            // Core's billing assign never checks a picked address-book id; shipping's does.
            $this->addressValidator->validate($quote, $billing);

            $orderId = $this->paymentInformationManagement->savePaymentInformationAndPlaceOrder(
                (int) $quote->getId(),
                $payment,
                $billing
            );

            return $result->setData([
                'success' => true,
                'order_id' => (int) $orderId,
                'redirect_url' => $this->resolveRedirectUrl((int) $orderId),
            ]);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            return $result->setData(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Storefront checkout place-order failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData(['success' => false, 'error' => __('We could not place your order.')]);
        }
    }

    private function buildPayment(string $methodCode): PaymentInterface
    {
        $payment = $this->paymentFactory->create();
        $payment->setMethod($methodCode);

        // Method-specific inputs pass through verbatim (Mollie issuer, hosted
        // tokens, …). PO number is a first-class field on the interface.
        $additional = (array) $this->request->getParam('additional_data', []);
        if ($additional) {
            $payment->setAdditionalData($additional);
        }
        $poNumber = (string) $this->request->getParam('po_number');
        if ($poNumber !== '') {
            $payment->setPoNumber($poNumber);
        }

        // Accepted agreement ids ride the payment extension attributes; the
        // CheckoutAgreements validation plugin reads them. Empty when disabled.
        $agreementIds = array_filter(array_map('intval', (array) $this->request->getParam('agreement_ids', [])));
        if ($agreementIds) {
            $ext = $payment->getExtensionAttributes();
            if ($ext && method_exists($ext, 'setAgreementIds')) {
                $ext->setAgreementIds($agreementIds);
                $payment->setExtensionAttributes($ext);
            }
        }

        return $payment;
    }

    /**
     * When "same as shipping", copy the quote's shipping address into a fresh
     * billing address (billing is only set at the payment step in Magento, so we
     * cannot rely on it already being on the quote). A virtual quote has no
     * shipping address: its billing address was saved by BillingInformation, so
     * that one is copied instead. Otherwise build it from the posted billing fields.
     */
    private function buildBillingAddress(\Magento\Quote\Model\Quote $quote): AddressInterface
    {
        if ((int) $this->request->getParam('billing_same', 1) === 1) {
            $source = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
            $address = $this->addressFactory->create();
            $address->setFirstname((string) $source->getFirstname());
            $address->setLastname((string) $source->getLastname());
            $address->setEmail((string) $source->getEmail() ?: null);
            $address->setStreet($source->getStreet() ?: ['']);
            $address->setCity((string) $source->getCity());
            $address->setPostcode((string) $source->getPostcode());
            $address->setCountryId((string) $source->getCountryId());
            $address->setTelephone((string) $source->getTelephone());
            $address->setCompany((string) $source->getCompany() ?: null);
            $address->setRegionId($source->getRegionId() ? (int) $source->getRegionId() : null);
            $address->setRegion($source->getRegion() ? (string) $source->getRegion() : null);
            $address->setCustomerAddressId($source->getCustomerAddressId() ? (int) $source->getCustomerAddressId() : null);
            return $address;
        }

        $street = (array) $this->request->getParam('billing_street', []);
        $street = array_values(array_filter(array_map('trim', $street), static fn ($l) => $l !== ''));

        $address = $this->addressFactory->create();
        $address->setFirstname((string) $this->request->getParam('billing_firstname'));
        $address->setLastname((string) $this->request->getParam('billing_lastname'));
        $address->setStreet($street ?: ['']);
        $address->setCity((string) $this->request->getParam('billing_city'));
        $address->setPostcode((string) $this->request->getParam('billing_postcode'));
        $address->setCountryId((string) $this->request->getParam('billing_country_id'));
        $address->setTelephone((string) $this->request->getParam('billing_telephone'));
        // Set both even when empty: core merges this into the quote's address key by key, so an
        // unset region would keep the one from before a country change (#286).
        $regionId = (int) $this->request->getParam('billing_region_id');
        $address->setRegionId($regionId > 0 ? $regionId : null);
        $region = (string) $this->request->getParam('billing_region');
        $address->setRegion($region !== '' ? $region : null);

        // A picked address-book entry is referenced by id (core validates it belongs to the
        // customer); a new one is only added to the book when the shopper asked.
        $customerAddressId = (int) $this->request->getParam('billing_customer_address_id');
        $address->setCustomerAddressId($customerAddressId > 0 ? $customerAddressId : null);
        $address->setSaveInAddressBook($customerAddressId > 0 ? 0 : (int) (bool) $this->request->getParam('billing_save_in_address_book'));

        return $address;
    }

    /**
     * Where to send the shopper after the order is placed:
     *  1. an injected redirect resolver (for PSPs whose target is dynamic per
     *     order, e.g. Mollie's paymentToken) — first non-null wins;
     *  2. the gateway's own `order_place_redirect_url` config (covers most
     *     redirect PSPs with no per-method code);
     *  3. a configured `method_code → route` map (di.xml defaults, overridden by
     *     the admin custom-gateway textarea);
     *  4. the native success page.
     */
    private function resolveRedirectUrl(int $orderId): string
    {
        try {
            $order = $this->orderRepository->get($orderId);

            foreach ($this->redirectResolvers as $resolver) {
                $resolved = $resolver->resolve($order);
                if ($resolved !== null && $resolved !== '') {
                    return $resolved;
                }
            }

            $payment = $order->getPayment();
            if ($payment) {
                $gatewayUrl = (string) $payment->getMethodInstance()->getConfigData('order_place_redirect_url');
                if ($gatewayUrl !== '') {
                    return $gatewayUrl;
                }
                $route = $this->getRedirectRoute((string) $payment->getMethod());
                if ($route !== '') {
                    return $this->url->getUrl($route);
                }
            }
        } catch (\Throwable $e) {
            // Never block a placed order on redirect resolution — fall back to success.
            $this->logger->error('Nebula Storefront checkout redirect resolution failed: ' . $e->getMessage());
        }

        return $this->url->getUrl('checkout/onepage/success');
    }

    private function getRedirectRoute(string $method): string
    {
        // Admin custom-gateway map overrides the di.xml defaults.
        $map = array_merge($this->redirectMap, $this->parseAdminMap());
        return $map[$method] ?? '';
    }

    /**
     * Parse the admin textarea (`method_code=route/path` per line) into a map.
     *
     * @return array<string,string>
     */
    private function parseAdminMap(): array
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::REDIRECT_MAP_CONFIG_PATH,
            ScopeInterface::SCOPE_STORE
        );
        $out = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || !str_contains($line, '=')) {
                continue;
            }
            [$code, $route] = array_map('trim', explode('=', $line, 2));
            if ($code !== '' && $route !== '') {
                $out[$code] = $route;
            }
        }
        return $out;
    }
}
