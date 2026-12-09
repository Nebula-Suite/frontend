<?php

declare(strict_types=1);

namespace Nebula\Checkout\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Magento\Quote\Api\ShipmentEstimationInterface;
use Nebula\Checkout\ViewModel\Price;
use Psr\Log\LoggerInterface;

/**
 * Native checkout shipping-rate estimation.
 *
 * POST an in-progress shipping address; returns the shipping methods Magento
 * computes for it. Same-origin + form_key authenticated (like the other
 * nft/checkout/* controllers); the quote is read from the checkout session,
 * never trusted from the client. Wraps the native ShipmentEstimation service
 * contract, so any third-party carrier/shipping extension that plugs into it is
 * rendered with no per-carrier code.
 */
class EstimateShipping implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly ShipmentEstimationInterface $shipmentEstimation,
        private readonly AddressInterfaceFactory $addressFactory,
        private readonly Price $price,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $quote = $this->checkoutSession->getQuote();

        if (!$quote->getItemsCount() || $quote->isVirtual()) {
            return $result->setData(['rates' => []]);
        }

        try {
            $address = $this->addressFactory->create();
            $address->setCountryId((string) $this->request->getParam('country_id'));
            $address->setRegionId((int) $this->request->getParam('region_id') ?: null);
            $address->setRegion((string) $this->request->getParam('region'));
            $address->setPostcode((string) $this->request->getParam('postcode'));
            $address->setCity((string) $this->request->getParam('city'));

            $methods = $this->shipmentEstimation->estimateByExtendedAddress((int) $quote->getId(), $address);

            $rates = [];
            foreach ($methods as $method) {
                if ($method->getErrorMessage()) {
                    continue;
                }
                $rates[] = [
                    'carrier_code' => (string) $method->getCarrierCode(),
                    'method_code' => (string) $method->getMethodCode(),
                    'carrier_title' => (string) $method->getCarrierTitle(),
                    'method_title' => (string) $method->getMethodTitle(),
                    'amount' => (float) $method->getAmount(),
                    'amount_label' => $this->price->format((float) $method->getAmount()),
                    // Stable id the client uses as the radio value / selection key.
                    'code' => $method->getCarrierCode() . '_' . $method->getMethodCode(),
                ];
            }

            return $result->setData(['rates' => $rates]);
        } catch (\Exception $e) {
            $this->logger->error('Nebula Storefront checkout estimate-shipping failed: ' . $e->getMessage());
            return $result->setData(['rates' => [], 'error' => __('We could not estimate shipping for that address.')]);
        }
    }
}
