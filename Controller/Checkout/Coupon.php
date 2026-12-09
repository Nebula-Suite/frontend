<?php

declare(strict_types=1);

namespace Nebula\Checkout\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Quote\Api\CartTotalRepositoryInterface;
use Magento\Quote\Api\CouponManagementInterface;
use Magento\Quote\Api\Data\TotalsInterface;
use Nebula\Checkout\ViewModel\Price;
use Psr\Log\LoggerInterface;

/**
 * Apply / remove a discount coupon during checkout.
 *
 * POST `coupon_code` (+ `remove=1` to clear); wraps the native CouponManagement
 * service and returns the recollected totals so the checkout summary updates
 * without leaving the page. Same-origin + form_key; quote from the checkout
 * session. The cart page has its own native coupon form — this is the in-checkout
 * equivalent for the Alpine summary.
 */
class Coupon implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly CouponManagementInterface $couponManagement,
        private readonly CartTotalRepositoryInterface $cartTotalRepository,
        private readonly Price $price,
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

        $cartId = (int) $quote->getId();
        $remove = (int) $this->request->getParam('remove') === 1;
        $code = trim((string) $this->request->getParam('coupon_code'));

        if (!$remove && $code === '') {
            return $result->setData(['success' => false, 'error' => __('Please enter a discount code.')]);
        }

        try {
            if ($remove) {
                $this->couponManagement->remove($cartId);
            } else {
                $this->couponManagement->set($cartId, $code);
            }

            $totals = $this->cartTotalRepository->get($cartId);
            return $result->setData([
                'success' => true,
                'applied_code' => (string) $totals->getCouponCode(),
                'totals' => $this->serializeTotals($totals),
            ]);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            // Invalid code: report it without changing anything.
            return $result->setData(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Storefront checkout coupon failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData(['success' => false, 'error' => __('We could not apply that discount code.')]);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function serializeTotals(TotalsInterface $totals): array
    {
        $fmt = fn ($v): string => $this->price->format((float) $v);
        $discount = (float) $totals->getDiscountAmount();

        return [
            'subtotal' => $fmt($totals->getSubtotal()),
            'discount' => $discount ? $fmt($discount) : null,
            'shipping' => $fmt($totals->getShippingAmount()),
            'tax' => $fmt($totals->getTaxAmount()),
            'grand_total' => $fmt($totals->getGrandTotal()),
        ];
    }
}
