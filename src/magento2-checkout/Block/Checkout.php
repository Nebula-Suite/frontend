<?php

declare(strict_types=1);

namespace Nebula\Checkout\Block;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Checkout\Model\Checkout\GuestCartMask;
use Nebula\Checkout\Model\Config as CheckoutConfig;
use Nebula\Checkout\Model\MarketingStylePool;
use Nebula\Checkout\Model\SkinPool;

/**
 * Native checkout foundation block.
 *
 * Replaces Magento\Checkout\Block\Onepage — whose only public API is the
 * KnockoutJS `jsLayout` / `getCheckoutConfig()`. This block exposes plain
 * server data (quote, line items, totals, the checkout-method gate) to
 * onepage.phtml. The reactive step state lives in the checkout Alpine
 * component, and order mutations go through the nft/checkout/* JSON controllers.
 *
 * The Magento\Checkout\Controller\Index\Index controller already guards this
 * page (empty/invalid cart and guest-checkout-disabled both redirect to cart),
 * so the block can assume a valid, checkout-eligible quote.
 */
class Checkout extends Template
{
    /** @param array<string, mixed> $data */
    public function __construct(
        Context $context,
        private readonly CheckoutSession $checkoutSession,
        private readonly CustomerSession $customerSession,
        private readonly CheckoutHelper $checkoutHelper,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AddressRepositoryInterface $addressRepository,
        private readonly CheckoutConfig $config,
        private readonly SkinPool $skinPool,
        private readonly StoreManagerInterface $storeManager,
        private readonly MarketingStylePool $marketingStylePool,
        private readonly GuestCartMask $guestCartMask,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Apply the store-selected checkout skin (config-driven, reset-immune): load
     * its CSS after the base skin and add its body class. A skin add-on is just a
     * SkinPool registration, so this needs no per-skin code and no template/layout
     * override. (The site header/footer are stripped for every checkout skin in
     * Observer\FocusedCheckoutShell — not a per-skin concern.)
     */
    protected function _prepareLayout(): self
    {
        $skin = $this->skinPool->get($this->config->getSkin());
        if ($skin) {
            if (!empty($skin['css'])) {
                $this->pageConfig->addPageAsset((string) $skin['css']);
            }
            if (!empty($skin['bodyClass'])) {
                $this->pageConfig->addBodyClass((string) $skin['bodyClass']);
            }
            // NOTE: the header/footer shell-strip is handled in
            // Observer\FocusedCheckoutShell (layout_generate_blocks_after) —
            // unsetElement() here (mid-_prepareLayout) corrupts the generation
            // pass and drops the block.
        }

        // Marketing style preset (independent of the skin): load its CSS if any.
        // The `minimal` preset has none (it is the base look). The template adds the
        // matching c-mkt-style--<code> class to the checkout root.
        $marketingStyle = $this->marketingStylePool->get($this->getMarketingStyleCode());
        if ($marketingStyle && !empty($marketingStyle['css'])) {
            $this->pageConfig->addPageAsset((string) $marketingStyle['css']);
        }

        return parent::_prepareLayout();
    }

    public function getQuote(): Quote
    {
        return $this->checkoutSession->getQuote();
    }

    /**
     * @return \Magento\Quote\Model\Quote\Item[]
     */
    public function getItems(): array
    {
        return $this->getQuote()->getAllVisibleItems();
    }

    /**
     * The collected totals of the address that carries them: billing for a virtual quote, else
     * shipping. The quote record has no discount column, so its own totals never list a discount.
     *
     * @return \Magento\Quote\Model\Quote\Address\Total[]
     */
    public function getTotals(): array
    {
        $quote = $this->getQuote();
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();

        return $address->getTotals();
    }

    public function isVirtual(): bool
    {
        return (bool) $this->getQuote()->isVirtual();
    }

    public function isCustomerLoggedIn(): bool
    {
        return $this->customerSession->isLoggedIn();
    }

    /** The guest cart id for the guest REST routes; empty for a signed-in customer. */
    public function getGuestCartId(): string
    {
        return $this->isCustomerLoggedIn() ? '' : $this->guestCartMask->get((int) $this->getQuote()->getId()) ?? '';
    }

    public function getCustomerEmail(): string
    {
        return $this->isCustomerLoggedIn()
            ? (string) $this->customerSession->getCustomer()->getEmail()
            : '';
    }

    public function isGuestCheckoutAllowed(): bool
    {
        return $this->checkoutHelper->isAllowedGuestCheckout($this->getQuote());
    }

    /**
     * The logged-in customer's default address for prefilling the checkout form,
     * or null (guest, or no saved address): the default billing address for a
     * virtual quote, whose first step takes billing details, else the default
     * shipping address. The template guards the country against the
     * allowed-countries list — a saved address in a now-disallowed country
     * prefills only the personal fields.
     *
     * @return array<string,string>|null
     */
    public function getCustomerDefaultAddress(): ?array
    {
        if (!$this->isCustomerLoggedIn()) {
            return null;
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
            $addressId = $this->isVirtual() ? $customer->getDefaultBilling() : $customer->getDefaultShipping();
            if (!$addressId) {
                return null;
            }
            $address = $this->addressRepository->getById((int) $addressId);
        } catch (\Throwable) {
            return null;
        }

        return $this->addressFields($address);
    }

    /**
     * The logged-in customer's address book for the checkout's saved address
     * choice: each entry is an address's form fields plus its id and a one-line
     * label. Empty for a guest, or when the customer cannot be read.
     *
     * @return list<array<string,string>>
     */
    public function getCustomerAddresses(): array
    {
        if (!$this->isCustomerLoggedIn()) {
            return [];
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
        } catch (\Throwable) {
            return [];
        }

        $addresses = [];
        foreach ($customer->getAddresses() ?? [] as $address) {
            $fields = $this->addressFields($address);
            $label = implode(', ', array_filter([
                trim($fields['firstname'] . ' ' . $fields['lastname']),
                $fields['street'],
                trim($fields['postcode'] . ' ' . $fields['city']),
                $fields['country_id'],
            ]));
            $addresses[] = ['id' => (string) $address->getId(), 'label' => $label] + $fields;
        }

        return $addresses;
    }

    /**
     * The ids of the customer's default shipping and billing addresses, empty
     * strings when unset or for a guest.
     *
     * @return array{shipping:string,billing:string}
     */
    public function getCustomerDefaultAddressIds(): array
    {
        $ids = ['shipping' => '', 'billing' => ''];
        if (!$this->isCustomerLoggedIn()) {
            return $ids;
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
        } catch (\Throwable) {
            return $ids;
        }

        return [
            'shipping' => (string) ($customer->getDefaultShipping() ?? ''),
            'billing' => (string) ($customer->getDefaultBilling() ?? ''),
        ];
    }

    /**
     * A saved address as checkout form fields (the form has one street line).
     *
     * @return array<string,string>
     */
    private function addressFields(AddressInterface $address): array
    {
        $street = $address->getStreet();
        $region = $address->getRegion();

        return [
            'firstname' => (string) $address->getFirstname(),
            'lastname' => (string) $address->getLastname(),
            'company' => (string) $address->getCompany(),
            'street' => (string) ($street[0] ?? ''),
            'city' => (string) $address->getCity(),
            'postcode' => (string) $address->getPostcode(),
            'region' => $region ? (string) $region->getRegion() : '',
            'region_id' => (string) ($address->getRegionId() ?: ''),
            'country_id' => (string) $address->getCountryId(),
            'telephone' => (string) $address->getTelephone(),
        ];
    }

    /**
     * The destination estimated in the cart (country, postcode, region, city), or null
     * when nothing was estimated or the quote ships nothing. It prefills a checkout that
     * has no saved address, so the estimate and its shipping rates carry over as in Luma.
     *
     * @return array<string,string>|null
     */
    public function getQuoteShippingEstimate(): ?array
    {
        if ($this->isVirtual()) {
            return null;
        }

        $address = $this->getQuote()->getShippingAddress();
        $countryId = (string) $address->getCountryId();
        if ($countryId === '') {
            return null;
        }

        return [
            'country_id' => $countryId,
            'postcode' => (string) $address->getPostcode(),
            'region' => (string) $address->getRegion(),
            'region_id' => (string) ($address->getRegionId() ?: ''),
            'city' => (string) $address->getCity(),
        ];
    }

    /* ---- Checkout-owned chrome (top bar) ----
       The storefront header/footer are stripped on checkout (see
       Observer\FocusedCheckoutShell), so the checkout renders its own minimal top
       bar: a store logo + a back-to-shop link. Both are config-driven and skin-
       agnostic (semantic .c-topbar__* classes against the --checkout-* tokens). */

    /**
     * Pixel size of the checkout logo file, or null when it cannot be read.
     *
     * @return array{width: int, height: int}|null
     */
    public function getLogoSize(): ?array
    {
        $url = (string) $this->getLogoUrl();
        $mediaBase = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $file = substr($url, strlen($mediaBase));
        if ($url === '' || str_contains($file, '..')) {
            return null;
        }

        try {
            $media = $this->_filesystem->getDirectoryRead(DirectoryList::MEDIA);
            if (!$media->isFile($file)) {
                return null;
            }
            $source = $media->readFile($file);
            if (str_ends_with(strtolower($file), '.svg')) {
                $viewBox = '/<svg\b[^>]*\sviewBox=["\']\s*\S+[\s,]+\S+[\s,]+([\d.]+)[\s,]+([\d.]+)/i';
                $size = preg_match($viewBox, $source, $box)
                    ? [(int) round((float) $box[1]), (int) round((float) $box[2])]
                    : null;
            } else {
                // Inside the try: PHP raises a notice on an empty file, which Magento turns into an exception.
                $size = getimagesizefromstring($source) ?: null;
            }
        } catch (\Throwable) {
            return null;
        }

        return $size && $size[0] && $size[1] ? ['width' => (int) $size[0], 'height' => (int) $size[1]] : null;
    }

    /**
     * Absolute URL of the checkout logo, or null to fall back to the store-name
     * text. Resolves the checkout-specific upload first, then the storefront theme
     * logo, so a store that already set a header logo gets a checkout logo for free.
     */
    public function getLogoUrl(): ?string
    {
        $mediaBase = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        $custom = $this->config->getCheckoutLogo();
        if ($custom !== '') {
            return $mediaBase . 'siteation/checkout/' . ltrim($custom, '/');
        }

        $headerLogo = $this->config->getHeaderLogoSrc();
        if ($headerLogo !== '') {
            return $mediaBase . 'logo/' . ltrim($headerLogo, '/');
        }

        return null;
    }

    /**
     * Alt text / text-logo fallback for the top bar: configured alt, else the store
     * information name, else "Store", matching the storefront header's text logo.
     */
    public function getLogoAlt(): string
    {
        $alt = trim($this->config->getLogoAlt());

        return $alt !== '' ? $alt : (string) __('Store');
    }

    /** Storefront home URL — the target of the logo and back-to-shop links. */
    public function getShopUrl(): string
    {
        return $this->storeManager->getStore()->getBaseUrl();
    }

    /** Whether the top bar shows the back-to-shop link (store config, default on). */
    public function isBackLinkEnabled(): bool
    {
        return $this->config->isBackLinkEnabled();
    }

    /**
     * The selected marketing style preset code, validated against the pool (falls
     * back to the default if an uninstalled preset is still configured). The
     * template renders it as a `c-mkt-style--<code>` class on the checkout root.
     */
    public function getMarketingStyleCode(): string
    {
        $code = $this->config->getMarketingStyle();

        return $this->marketingStylePool->has($code) ? $code : CheckoutConfig::DEFAULT_MARKETING_STYLE;
    }
}
