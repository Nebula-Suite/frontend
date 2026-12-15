<?php

declare(strict_types=1);

namespace Nebula\Checkout\Controller\Checkout;

use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\BillingAddressManagementInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Nebula\Checkout\Model\Checkout\PaymentDetailsSerializer;
use Nebula\Checkout\Model\Checkout\SavedAddressValidator;
use Psr\Log\LoggerInterface;

/**
 * Save the contact + billing details of a virtual quote.
 *
 * A quote holding only virtual or downloadable items has nothing to ship, so it
 * skips the delivery step, as Luma does: the shopper enters an email and a
 * billing address, and the payment step follows. Wraps the native
 * BillingAddressManagement service contract, then answers the payable methods
 * and recollected totals from PaymentInformationManagement. Same-origin +
 * form_key; the quote comes from the checkout session.
 */
class BillingInformation implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly CustomerSession $customerSession,
        private readonly BillingAddressManagementInterface $billingAddressManagement,
        private readonly PaymentInformationManagementInterface $paymentInformationManagement,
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
        // A quote with something to ship must go through the delivery step.
        if (!$quote->isVirtual()) {
            return $result->setData(['success' => false, 'error' => __('Please choose a shipping method.')]);
        }

        $email = trim((string) $this->request->getParam('email'));
        if (!$this->customerSession->isLoggedIn() && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $result->setData(['success' => false, 'error' => __('Please enter a valid email address.')]);
        }

        try {
            $cartId = (int) $quote->getId();
            // Magento reads a guest's order email from the billing address when the quote has none.
            $address = $this->buildAddress($email);
            // Core's billing assign never checks a picked address-book id; shipping's does.
            $this->addressValidator->validate($quote, $address);
            $this->billingAddressManagement->assign($cartId, $address);
            $details = $this->paymentInformationManagement->getPaymentInformation($cartId);

            return $result->setData([
                'success' => true,
                'payment_methods' => $this->serializer->paymentMethods($details),
                'totals' => $this->serializer->totals($details, true),
            ]);
        } catch (LocalizedException $e) {
            return $result->setData(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Storefront checkout billing-information failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData([
                'success' => false,
                'error' => __('We could not save your billing information.'),
            ]);
        }
    }

    private function buildAddress(string $email): AddressInterface
    {
        $street = (array) $this->request->getParam('street', []);
        $street = array_values(array_filter(array_map('trim', $street), static fn ($l) => $l !== ''));

        $address = $this->addressFactory->create();
        $address->setFirstname((string) $this->request->getParam('firstname'));
        $address->setLastname((string) $this->request->getParam('lastname'));
        $address->setEmail($email !== '' ? $email : null);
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
