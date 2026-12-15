<?php

declare(strict_types=1);

/**
 * Nebula Storefront — NL test-customer seed (dev only).
 *
 * Idempotent seed so checkout/address testing always has EU customers with a
 * valid default shipping+billing address in an ALLOWED country. The store's
 * allowed-countries list is EU-only, so the Luma sample customer (Veronica
 * Costello, US address) and fresh accounts have no usable default address —
 * which broke address-book prefill testing. Re-run any time:
 *
 *   php package-source/frontend/dev/seed-nl-test-data.php
 *
 * Seeds:
 *   - nl-tester@example.com / NftCheckout1!  (dedicated NL test customer)
 *   - ensures Veronica Costello (roni_cost@example.com) has an NL default address
 *   - ensures Veronica has a 2nd NL shipping address (Rotterdam) so the
 *     ship-to-multiple-addresses flow has >=2 destinations to pick from
 *
 * Safe to run repeatedly: existing customers are reused, the NL default address
 * is created only when missing. Never wire this into a production module —
 * it lives in the devdocs package as a dev tool, not a data patch.
 */

use Magento\Framework\App\Bootstrap;

require dirname(__DIR__, 4) . '/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');

$customerRepository = $om->get(\Magento\Customer\Api\CustomerRepositoryInterface::class);
$addressRepository = $om->get(\Magento\Customer\Api\AddressRepositoryInterface::class);
$accountManagement = $om->get(\Magento\Customer\Api\AccountManagementInterface::class);
$customerFactory = $om->get(\Magento\Customer\Api\Data\CustomerInterfaceFactory::class);
$addressFactory = $om->get(\Magento\Customer\Api\Data\AddressInterfaceFactory::class);
$storeManager = $om->get(\Magento\Store\Model\StoreManagerInterface::class);

/** The NL address every seeded customer gets as default shipping + billing. */
$nlAddress = static function (int $customerId, string $firstname, string $lastname) use ($addressFactory) {
    $address = $addressFactory->create();
    $address->setCustomerId($customerId)
        ->setFirstname($firstname)
        ->setLastname($lastname)
        ->setStreet(['Damrak 1'])
        ->setCity('Amsterdam')
        ->setPostcode('1012 AB')
        ->setCountryId('NL')
        ->setTelephone('0612345678')
        ->setIsDefaultShipping(true)
        ->setIsDefaultBilling(true);
    return $address;
};

/** Ensure the customer has an NL default shipping address; create one if missing. */
$ensureNlDefault = static function ($customer, string $firstname, string $lastname) use ($customerRepository, $addressRepository, $nlAddress) {
    if ($customer->getDefaultShipping()) {
        echo "  default shipping already set (address id {$customer->getDefaultShipping()})\n";
        return;
    }
    $saved = $addressRepository->save($nlAddress((int) $customer->getId(), $firstname, $lastname));
    echo "  created NL default address id {$saved->getId()}\n";
    // Re-read so the default_shipping/billing links are reflected.
    $customerRepository->getById((int) $customer->getId());
};

/**
 * Ensure the customer has a SECOND NL shipping address (non-default), so the
 * ship-to-multiple-addresses flow (Multishipping) has >=2 destinations to pick
 * from. Keyed on the distinct Rotterdam street so re-runs don't duplicate it.
 */
$ensureSecondAddress = static function ($customer, string $firstname, string $lastname) use ($customerRepository, $addressRepository, $addressFactory) {
    $marker = 'Coolsingel 40';
    foreach ($customerRepository->getById((int) $customer->getId())->getAddresses() as $existing) {
        $street = $existing->getStreet();
        if (is_array($street) && in_array($marker, $street, true)) {
            echo "  2nd shipping address already present (id {$existing->getId()})\n";
            return;
        }
    }
    $second = $addressFactory->create();
    $second->setCustomerId((int) $customer->getId())
        ->setFirstname($firstname)
        ->setLastname($lastname)
        ->setStreet([$marker])
        ->setCity('Rotterdam')
        ->setPostcode('3011 AD')
        ->setCountryId('NL')
        ->setTelephone('0687654321')
        ->setIsDefaultShipping(false)
        ->setIsDefaultBilling(false);
    $saved = $addressRepository->save($second);
    echo "  created 2nd NL shipping address id {$saved->getId()} (Rotterdam)\n";
};

$websiteId = (int) $storeManager->getWebsite()->getId();

// 1. Dedicated NL test customer.
echo "nl-tester@example.com:\n";
try {
    $customer = $customerRepository->get('nl-tester@example.com');
    echo "  exists (id {$customer->getId()})\n";
} catch (\Magento\Framework\Exception\NoSuchEntityException) {
    $data = $customerFactory->create();
    $data->setWebsiteId($websiteId)
        ->setEmail('nl-tester@example.com')
        ->setFirstname('NL')
        ->setLastname('Tester');
    $customer = $accountManagement->createAccount($data, 'NftCheckout1!');
    echo "  created (id {$customer->getId()}) password NftCheckout1!\n";
}
$ensureNlDefault($customer, 'NL', 'Tester');

// 2. Veronica Costello — give the Luma sample customer a usable EU default.
echo "roni_cost@example.com (Veronica Costello):\n";
try {
    $veronica = $customerRepository->get('roni_cost@example.com');
    $ensureNlDefault($veronica, 'Veronica', 'Costello');
    $ensureSecondAddress($veronica, 'Veronica', 'Costello');
} catch (\Magento\Framework\Exception\NoSuchEntityException) {
    echo "  not present — skipped\n";
}

echo "Done.\n";
