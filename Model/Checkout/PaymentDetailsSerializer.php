<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Checkout;

use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Nebula\Checkout\ViewModel\Price;

/**
 * Turns a PaymentDetails answer (payable methods + recollected totals) into the
 * JSON shape the checkout component renders the payment step and summary from.
 */
class PaymentDetailsSerializer
{
    public function __construct(
        private readonly Price $price
    ) {
    }

    /**
     * @return array<int,array{code:string,title:string}>
     */
    public function paymentMethods(PaymentDetailsInterface $details): array
    {
        $methods = [];
        foreach ($details->getPaymentMethods() as $method) {
            $methods[] = ['code' => (string) $method->getCode(), 'title' => (string) $method->getTitle()];
        }
        return $methods;
    }

    /**
     * @param bool $virtual a virtual quote has no shipping line, so none is reported
     * @return array<string,mixed>
     */
    public function totals(PaymentDetailsInterface $details, bool $virtual = false): array
    {
        $totals = $details->getTotals();
        if (!$totals) {
            return [];
        }
        // The TotalsInterface getters can return numeric strings, so cast inside.
        $fmt = fn ($v): string => $this->price->format((float) $v);
        $discount = (float) $totals->getDiscountAmount();

        return [
            'subtotal' => $fmt($totals->getSubtotal()),
            'discount' => $discount ? $fmt($discount) : null,
            'shipping' => $virtual ? null : $fmt($totals->getShippingAmount()),
            'tax' => $fmt($totals->getTaxAmount()),
            'grand_total' => $fmt($totals->getGrandTotal()),
        ];
    }
}
