<?php

declare(strict_types=1);

namespace Nebula\Checkout\Controller\Checkout;

use Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Nebula\Checkout\Model\Checkout\PaymentDetailsSerializer;
use Nebula\Checkout\Model\Checkout\SavedAddressValidator;
use Psr\Log\LoggerInterface;

/**
 * Save checkout shipping information.
 *
 * POST the shipping address + chosen carrier/method; wraps the native
 * ShippingInformationManagement service contract, which validates the address,
 * applies the method, recollects totals and returns the payable payment methods.
 * Same-origin + form_key; the quote comes from the checkout session. Billing
 * defaults to the shipping address here; PaymentInformation makes it independent
 * (same-as-shipping toggle / distinct billing form). Returns the payment methods
 * (rendered generically) + refreshed totals for the summary.
 */
class ShippingInformation implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly ShippingInformationManagementInterface $shippingInformationManagement,
        private readonly ShippingInformationInterfaceFactory $shippingInformationFactory,
        private readonly AddressInterfaceFactory $addressFactory,
        private readonly SavedAddressValidator $addressValidator,
        private readonly PaymentDetailsSerializer $serializer,
        private readonly LoggerInterface $logger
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

        $carrierCode = (string) $this->request->getParam('carrier_code');
        $methodCode = (string) $this->request->getParam('method_code');
        if ($carrierCode === '' || $methodCode === '') {
            return $result->setData(['success' => false, 'error' => __('Please select a shipping method.')]);
        }

        try {
            $address = $this->buildAddress();
            // Core validates this too, but words an unknown id apart from a foreign one.
            $this->addressValidator->validate($quote, $address);

            $information = $this->shippingInformationFactory->create();
            $information->setShippingAddress($address);
            // Billing defaults to the shipping address here; PaymentInformation
            // makes it independent (same-as-shipping toggle / distinct billing form).
            // Its own object, never saved to the book: the shipping address
            // already is when the shopper asked.
            $billing = $this->buildAddress();
            $billing->setSaveInAddressBook(0);
            $information->setBillingAddress($billing);
            $information->setShippingCarrierCode($carrierCode);
            $information->setShippingMethodCode($methodCode);

            /** @var PaymentDetailsInterface $details */
            $details = $this->shippingInformationManagement->saveAddressInformation(
                (int) $quote->getId(),
                $information
            );

            return $result->setData([
                'success' => true,
                'payment_methods' => $this->serializer->paymentMethods($details),
                'totals' => $this->serializer->totals($details),
            ]);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            return $result->setData(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Storefront checkout shipping-information failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData([
                'success' => false,
                'error' => __('We could not save your shipping information.'),
            ]);
        }
    }

    private function buildAddress(): AddressInterface
    {
        $street = (array) $this->request->getParam('street', []);
        $street = array_values(array_filter(array_map('trim', $street), static fn ($l) => $l !== ''));

        $address = $this->addressFactory->create();
        $address->setFirstname((string) $this->request->getParam('firstname'));
        $address->setLastname((string) $this->request->getParam('lastname'));
        $address->setEmail((string) $this->request->getParam('email') ?: null);
        $address->setStreet($street ?: ['']);
        $address->setCity((string) $this->request->getParam('city'));
        $address->setPostcode((string) $this->request->getParam('postcode'));
        $address->setCountryId((string) $this->request->getParam('country_id'));
        $address->setTelephone((string) $this->request->getParam('telephone'));
        $address->setCompany((string) $this->request->getParam('company') ?: null);

        // Set both even when empty: core merges this into the quote's address key by key, so an
        // unset region would keep the one from before a country change (#286).
        $regionId = (int) $this->request->getParam('region_id');
        $address->setRegionId($regionId > 0 ? $regionId : null);
        $region = (string) $this->request->getParam('region');
        $address->setRegion($region !== '' ? $region : null);

        // A picked address-book entry is referenced by id (core validates it belongs to the
        // customer); a new one is only added to the book when the shopper asked.
        $customerAddressId = (int) $this->request->getParam('customer_address_id');
        $address->setCustomerAddressId($customerAddressId > 0 ? $customerAddressId : null);
        $address->setSaveInAddressBook($customerAddressId > 0 ? 0 : (int) (bool) $this->request->getParam('save_in_address_book'));

        return $address;
    }
}
