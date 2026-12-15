<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Checkout;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\QuoteAddressValidator;

/**
 * Refuse an address-book id the cart's customer does not own, in one message.
 *
 * Core's validator words a nonexistent id differently from another customer's,
 * which lets a signed-in shopper probe which address ids exist.
 */
class SavedAddressValidator
{
    public function __construct(
        private readonly QuoteAddressValidator $addressValidator
    ) {
    }

    /**
     * Validate a picked address-book id against the cart's customer.
     *
     * @param CartInterface $cart the quote the address is for
     * @param AddressInterface $address the shipping or billing address posted
     * @return void
     * @throws LocalizedException when the id is not one of the customer's own addresses
     */
    public function validate(CartInterface $cart, AddressInterface $address): void
    {
        try {
            $this->addressValidator->validateForCart($cart, $address);
        } catch (NoSuchEntityException) {
            throw new LocalizedException(__('Please choose one of your saved addresses.'));
        }
    }
}
