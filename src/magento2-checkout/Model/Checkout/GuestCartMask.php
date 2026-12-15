<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Checkout;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;

/**
 * The masked id of a guest quote, the cart id the guest REST routes take
 * (/V1/guest-carts/:cartId/...). Created on first use when the quote has none. A cart with no
 * saved quote has no id to mask, and a mask row for quote 0 would fail its foreign key.
 */
class GuestCartMask
{
    public function __construct(
        private readonly QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId,
        private readonly QuoteIdMaskFactory $quoteIdMaskFactory,
        private readonly QuoteIdMaskResource $quoteIdMaskResource
    ) {
    }

    public function get(int $quoteId): ?string
    {
        if ($quoteId <= 0) {
            return null;
        }

        try {
            return (string) $this->quoteIdToMaskedQuoteId->execute($quoteId);
        } catch (NoSuchEntityException) {
            $mask = $this->quoteIdMaskFactory->create()->setQuoteId($quoteId);
            $this->quoteIdMaskResource->save($mask);

            return (string) $mask->getMaskedId();
        }
    }
}
