<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\RegionInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Checkout\Block\Checkout;
use Nebula\Checkout\Model\Checkout\GuestCartMask;
use Nebula\Checkout\Model\Config;
use Nebula\Checkout\Model\MarketingStylePool;
use Nebula\Checkout\Model\SkinPool;

/**
 * The checkout page itself: the chrome it owns and the address it prefills.
 *
 * The storefront header and footer are stripped on this page, so the block renders its own top bar —
 * which makes the logo resolution the only thing between a checkout and a page with no brand mark on
 * it. Three sources in order, and the middle one is why a store that already uploaded a theme logo
 * gets a checkout logo for free.
 *
 * The prefill is the other half. A logged-in shopper's saved address fills the form, and every way
 * that can be absent — a guest, no default address, a customer or address the repository cannot load
 * — has to end in "no prefill" rather than an exception on a page the shopper is trying to pay on.
 */
class CheckoutPageTest extends TestCase
{
    /** @var list<int> address ids the block looked up, in order */
    private array $requestedAddressIds = [];

    // ── the top bar ────────────────────────────────────────────────────────────────────────────

    /**
     * The resolution order. A checkout-specific upload wins; the theme's header logo is the middle
     * step that makes this free for a store that already has one; and null means the template falls
     * back to the store name as text rather than rendering a broken image.
     */
    #[DataProvider('logoProvider')]
    public function testTheTopBarLogoResolvesThroughThreeSources(string $checkout, string $header, ?string $expected): void
    {
        $block = $this->checkoutBlock([
            Config::XML_PATH_LOGO => $checkout,
            'design/header/logo_src' => $header,
        ]);

        $this->assertSame($expected, $block->getLogoUrl());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string|null}>
     */
    public static function logoProvider(): array
    {
        return [
            'a checkout logo was uploaded' => [
                'checkout.svg',
                'theme.png',
                'https://shop.test/media/siteation/checkout/checkout.svg',
            ],
            'only the theme logo is set' => ['', 'theme.png', 'https://shop.test/media/logo/theme.png'],
            'neither is set' => ['', '', null],
        ];
    }

    /**
     * A stored path that begins with a slash would otherwise produce a double one, and a media URL
     * with `//` in the middle 404s on most webservers rather than being normalised away.
     */
    #[DataProvider('leadingSlashProvider')]
    public function testAStoredPathWithALeadingSlashDoesNotDoubleUp(string $setting, string $path, string $expected): void
    {
        $block = $this->checkoutBlock([$setting => $path]);

        $this->assertSame($expected, $block->getLogoUrl());
    }

    /**
     * Both sources, because they are two separate joins: fixing one and not the other leaves the
     * store that uses the theme logo with the broken URL.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function leadingSlashProvider(): array
    {
        $checkout = 'https://shop.test/media/siteation/checkout/checkout.svg';
        $theme = 'https://shop.test/media/logo/theme.png';

        return [
            'the checkout logo, no slash' => [Config::XML_PATH_LOGO, 'checkout.svg', $checkout],
            'the checkout logo, one slash' => [Config::XML_PATH_LOGO, '/checkout.svg', $checkout],
            'the checkout logo, several' => [Config::XML_PATH_LOGO, '///checkout.svg', $checkout],
            'the theme logo, no slash' => ['design/header/logo_src', 'theme.png', $theme],
            'the theme logo, one slash' => ['design/header/logo_src', '/theme.png', $theme],
            'the theme logo, several' => ['design/header/logo_src', '///theme.png', $theme],
        ];
    }

    #[DataProvider('logoSizeProvider')]
    public function testTheLogoSizeIsReadFromTheFile(string $logo, ?string $content, ?array $expected): void
    {
        $block = $this->checkoutBlock([Config::XML_PATH_LOGO => $logo], media: $content);

        // Magento turns every PHP notice into an exception.
        set_error_handler(static fn (int $level, string $message) => throw new \ErrorException($message));
        try {
            $this->assertSame($expected, $block->getLogoSize());
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return array<string, array{0: string, 1: string|null, 2: array{width: int, height: int}|null}>
     */
    public static function logoSizeProvider(): array
    {
        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAC0lEQVR4nGNgQAcAABIAAeRVjecAAAAASUVORK5CYII='
        );

        return [
            'a raster file' => ['logo.png', $png, ['width' => 2, 'height' => 1]],
            'an SVG with a viewBox' => ['logo.svg', '<svg viewBox="0 0 120 32">', ['width' => 120, 'height' => 32]],
            'an SVG without one' => ['logo.svg', '<svg>', null],
            'an empty file' => ['logo.png', '', null],
            'a cut off file' => ['logo.png', substr($png, 0, 2), null],
            'a missing file' => ['logo.png', null, null],
            'no logo' => ['', null, null],
        ];
    }

    /**
     * The alt text doubles as the text logo when there is no image, so it is never
     * empty, and it never shows the store view name (the header does not either).
     */
    #[DataProvider('logoAltProvider')]
    public function testTheLogoAltFallsBackToTheStoreName(string $configuredAlt, string $storeName, string $expected): void
    {
        $block = $this->checkoutBlock([
            'design/header/logo_alt' => $configuredAlt,
            'general/store_information/name' => $storeName,
        ]);

        $this->assertSame($expected, $block->getLogoAlt());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function logoAltProvider(): array
    {
        return [
            'alt text is configured' => ['Acme Checkout', 'Acme Ltd', 'Acme Checkout'],
            'only the store name is' => ['', 'Acme Ltd', 'Acme Ltd'],
            'neither is' => ['', '', 'Store'],
        ];
    }

    public function testTheBackLinkPointsAtTheStorefrontRoot(): void
    {
        $this->assertSame('https://shop.test/', $this->checkoutBlock([])->getShopUrl());
    }

    // ── the marketing style, validated against what is installed ───────────────────────────────

    /**
     * A store can stay configured for a preset whose module was uninstalled. The code becomes a
     * `c-mkt-style--<code>` class on the checkout root, so an unvalidated one is a class no
     * stylesheet defines — the checkout renders unstyled rather than falling back.
     */
    #[DataProvider('marketingStyleProvider')]
    public function testTheMarketingStyleFallsBackWhenItsPresetIsGone(string $configured, string $expected): void
    {
        $block = $this->checkoutBlock(
            [Config::XML_PATH_MARKETING_STYLE => $configured],
            styles: ['minimal' => ['label' => 'Minimal'], 'cards' => ['label' => 'Cards']]
        );

        $this->assertSame($expected, $block->getMarketingStyleCode());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function marketingStyleProvider(): array
    {
        return [
            'a preset that is installed' => ['cards', 'cards'],
            'one that is not' => ['shopify-badges', Config::DEFAULT_MARKETING_STYLE],
            'nothing chosen' => ['', Config::DEFAULT_MARKETING_STYLE],
        ];
    }

    // ── the order summary ──────────────────────────────────────────────────────────────────────

    /**
     * The quote record has no discount column, so only an address lists the discount a coupon
     * already on the quote gives; the summary must read the address that carries the totals.
     */
    #[DataProvider('totalsAddressProvider')]
    public function testTheSummaryTotalsComeFromTheAddressThatCarriesThem(bool $virtual, string $expected): void
    {
        $block = $this->checkoutBlock([], virtual: $virtual);

        $this->assertSame(['discount' => $expected], $block->getTotals());
    }

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function totalsAddressProvider(): array
    {
        return [
            'a shippable quote' => [false, 'shipping address totals'],
            'a virtual quote' => [true, 'billing address totals'],
        ];
    }

    // ── the prefilled address ──────────────────────────────────────────────────────────────────

    /** A guest who estimated shipping in the cart starts checkout on that destination. */
    public function testTheCartEstimatePrefillsTheDestination(): void
    {
        $block = $this->checkoutBlock([], estimate: [
            'country_id' => 'NL',
            'postcode' => '1011AB',
            'region' => '',
            'region_id' => null,
            'city' => null,
        ]);

        $this->assertSame([
            'country_id' => 'NL',
            'postcode' => '1011AB',
            'region' => '',
            'region_id' => '',
            'city' => '',
        ], $block->getQuoteShippingEstimate());
    }

    /**
     * No country means nothing was estimated, and a quote with nothing to ship opens on billing
     * details, which a shipping estimate must not fill.
     *
     * @param array<string, mixed> $estimate
     */
    #[DataProvider('noEstimateProvider')]
    public function testThereIsNoEstimateToCarryOver(array $estimate, bool $virtual): void
    {
        $block = $this->checkoutBlock([], estimate: $estimate, virtual: $virtual);

        $this->assertNull($block->getQuoteShippingEstimate());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function noEstimateProvider(): array
    {
        return [
            'nothing estimated' => [['country_id' => null, 'postcode' => null], false],
            'a virtual quote' => [['country_id' => 'NL', 'postcode' => '1011AB'], true],
        ];
    }


    public function testALoggedInShoppersDefaultAddressPrefillsTheForm(): void
    {
        $block = $this->checkoutBlock([], loggedIn: true, address: [
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'company' => 'Analytical Engines Ltd',
            'street' => ['12 Marylebone Rd', 'Floor 2'],
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'region' => 'Greater London',
            'region_id' => 43,
            'country_id' => 'GB',
            'telephone' => '020 7946 0958',
        ]);

        $this->assertSame([
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'company' => 'Analytical Engines Ltd',
            'street' => '12 Marylebone Rd',
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'region' => 'Greater London',
            'region_id' => '43',
            'country_id' => 'GB',
            'telephone' => '020 7946 0958',
        ], $block->getCustomerDefaultAddress());
    }

    /**
     * One line, because the checkout form has one street field. Taking the whole array would put
     * `Array` in the input, and taking the last line would drop the house number.
     */
    public function testOnlyTheFirstStreetLinePrefills(): void
    {
        $block = $this->checkoutBlock([], loggedIn: true, address: ['street' => ['Line one', 'Line two']]);

        $this->assertSame('Line one', $block->getCustomerDefaultAddress()['street']);
    }

    /**
     * A quote with nothing to ship opens on billing details, so it prefills from the default
     * billing address rather than the shipping one, which can belong to someone else.
     */
    public function testAVirtualQuotePrefillsFromTheDefaultBillingAddress(): void
    {
        $this->checkoutBlock([], loggedIn: true, address: ['city' => 'London'], virtual: true)->getCustomerDefaultAddress();
        $this->checkoutBlock([], loggedIn: true, address: ['city' => 'London'])->getCustomerDefaultAddress();

        $this->assertSame([16, 15], $this->requestedAddressIds);
    }

    /** An address stored without a street still prefills the rest rather than erroring. */
    public function testAnAddressWithNoStreetPrefillsAnEmptyOne(): void
    {
        $block = $this->checkoutBlock([], loggedIn: true, address: ['street' => [], 'city' => 'London']);

        $this->assertSame('', $block->getCustomerDefaultAddress()['street']);
        $this->assertSame('London', $block->getCustomerDefaultAddress()['city']);
    }

    /** A country with no regions has no region object, which is an empty string and not a crash. */
    public function testAnAddressWithNoRegionPrefillsAnEmptyOne(): void
    {
        $block = $this->checkoutBlock([], loggedIn: true, address: ['region' => null]);

        $this->assertSame('', $block->getCustomerDefaultAddress()['region']);
    }

    /**
     * Every way there can be no prefill ends in null, and the shopper types their address as a guest
     * would. This is the page they are trying to pay on, so a failure to read a saved address must
     * not be a failure to check out.
     *
     * @param array<string, mixed>|\Throwable|null $address
     */
    #[DataProvider('noPrefillProvider')]
    public function testThereIsNoPrefillWhenTheAddressCannotBeRead(bool $loggedIn, mixed $address): void
    {
        $block = $this->checkoutBlock([], loggedIn: $loggedIn, address: $address);

        $this->assertNull($block->getCustomerDefaultAddress());
    }

    /**
     * The address book is offered as choices, each entry carrying its id for the controllers and a
     * one-line label for the picker, with the same fields the prefill uses.
     */
    public function testTheAddressBookIsOfferedWithIdsAndLabels(): void
    {
        $block = $this->checkoutBlock([], loggedIn: true, address: [
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'street' => ['12 Marylebone Rd'],
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'country_id' => 'GB',
        ]);

        $addresses = $block->getCustomerAddresses();

        $this->assertCount(1, $addresses);
        $this->assertSame('15', $addresses[0]['id']);
        $this->assertSame('Ada Lovelace, 12 Marylebone Rd, NW1 5LS London, GB', $addresses[0]['label']);
        $this->assertSame('12 Marylebone Rd', $addresses[0]['street']);
        $this->assertSame(['shipping' => '15', 'billing' => '16'], $block->getCustomerDefaultAddressIds());
    }

    /**
     * Like the prefill, an unreadable address book is no address book: the shopper types an address.
     *
     * @param array<string, mixed>|\Throwable|null $address
     */
    #[DataProvider('noPrefillProvider')]
    public function testThereIsNoAddressBookWhenItCannotBeRead(bool $loggedIn, mixed $address): void
    {
        $block = $this->checkoutBlock([], loggedIn: $loggedIn, address: $address);

        $this->assertSame([], $block->getCustomerAddresses());
        if (!is_array($address)) {
            $this->assertSame(['shipping' => '', 'billing' => ''], $block->getCustomerDefaultAddressIds());
        }
    }

    /**
     * @return array<string, array{0: bool, 1: mixed}>
     */
    public static function noPrefillProvider(): array
    {
        return [
            'a guest' => [false, ['city' => 'London']],
            'no default shipping address saved' => [true, null],
            'the customer record is gone' => [true, new NoSuchEntityException(new Phrase('No such entity.'))],
            'the address lookup broke' => [true, new \RuntimeException('SQLSTATE[HY000]')],
            'a changed signature' => [true, new \TypeError('getById(): Argument #1')],
        ];
    }

    public function testGuestCartIdIsExposedToGuestsOnly(): void
    {
        $this->assertSame('masked-cart-id', $this->checkoutBlock([])->getGuestCartId());
        $this->assertSame('', $this->checkoutBlock([], loggedIn: true)->getGuestCartId());
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $styles
     * @param array<string, mixed>|\Throwable|null $address the default address, or why not
     * @param array<string, mixed> $estimate the quote's shipping address fields
     */
    private function checkoutBlock(
        array $config,
        bool $loggedIn = false,
        mixed $address = null,
        array $styles = ['minimal' => ['label' => 'Minimal']],
        bool $virtual = false,
        array $estimate = [],
        ?string $media = null
    ): Checkout {
        $customerSession = $this->createStub(CustomerSession::class);
        $customerSession->method('isLoggedIn')->willReturn($loggedIn);
        $customerSession->method('getCustomerId')->willReturn(7);

        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getDefaultShipping')->willReturn(is_array($address) ? '15' : null);
        $customer->method('getDefaultBilling')->willReturn(is_array($address) ? '16' : null);

        $customerRepository = $this->createStub(CustomerRepositoryInterface::class);
        $customerRepository->method('getById')->willReturnCallback(
            static function () use ($address, $customer): CustomerInterface {
                if ($address instanceof \Throwable) {
                    throw $address;
                }

                return $customer;
            }
        );

        $buildAddress = function (int $id) use ($address): AddressInterface {
            $row = is_array($address) ? $address : [];

            $stub = $this->createStub(AddressInterface::class);
            $stub->method('getId')->willReturn($id);
            foreach (
                [
                'getFirstname' => 'firstname',
                'getLastname' => 'lastname',
                'getCompany' => 'company',
                'getCity' => 'city',
                'getPostcode' => 'postcode',
                'getCountryId' => 'country_id',
                'getTelephone' => 'telephone',
                ] as $method => $key
            ) {
                $stub->method($method)->willReturn($row[$key] ?? '');
            }
            $stub->method('getStreet')->willReturn($row['street'] ?? []);
            $stub->method('getRegionId')->willReturn($row['region_id'] ?? null);

            // array_key_exists, not ??: a test that says `'region' => null` means "this
            // address has no region", and `??` would hand back the default instead.
            $regionName = array_key_exists('region', $row) ? $row['region'] : 'Greater London';
            if ($regionName === null) {
                $stub->method('getRegion')->willReturn(null);
            } else {
                $region = $this->createStub(RegionInterface::class);
                $region->method('getRegion')->willReturn($regionName);
                $stub->method('getRegion')->willReturn($region);
            }

            return $stub;
        };
        $customer->method('getAddresses')->willReturn(is_array($address) ? [$buildAddress(15)] : null);

        $addressRepository = $this->createStub(AddressRepositoryInterface::class);
        $addressRepository->method('getById')->willReturnCallback(
            function (int $id) use ($buildAddress): AddressInterface {
                $this->requestedAddressIds[] = $id;

                return $buildAddress($id);
            }
        );

        $shippingAddress = $this->createStub(QuoteAddress::class);
        foreach (
            [
            'getCountryId' => 'country_id',
            'getPostcode' => 'postcode',
            'getRegion' => 'region',
            'getRegionId' => 'region_id',
            'getCity' => 'city',
            ] as $method => $key
        ) {
            $shippingAddress->method($method)->willReturn($estimate[$key] ?? null);
        }

        $shippingAddress->method('getTotals')->willReturn(['discount' => 'shipping address totals']);
        $billingAddress = $this->createStub(QuoteAddress::class);
        $billingAddress->method('getTotals')->willReturn(['discount' => 'billing address totals']);

        $guestCartMask = $this->createStub(GuestCartMask::class);
        $guestCartMask->method('get')->willReturn('masked-cart-id');

        $quote = $this->createStub(Quote::class);
        $quote->method('isVirtual')->willReturn($virtual);
        $quote->method('getShippingAddress')->willReturn($shippingAddress);
        $quote->method('getBillingAddress')->willReturn($billingAddress);
        $quote->method('getTotals')->willReturn([]);
        $checkoutSession = $this->createStub(CheckoutSession::class);
        $checkoutSession->method('getQuote')->willReturn($quote);

        return new Checkout(
            $this->blockContext($config, media: $media),
            $checkoutSession,
            $customerSession,
            $this->createStub(CheckoutHelper::class),
            $customerRepository,
            $addressRepository,
            new Config($this->scopeConfig($config)),
            new SkinPool(['default' => ['label' => 'Default']]),
            $this->storeManager(),
            new MarketingStylePool($styles),
            $guestCartMask
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function scopeConfig(array $config): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $config[$path] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool) ($config[$path] ?? false)
        );

        return $scopeConfig;
    }

    private function storeManager(): StoreManagerInterface
    {
        // The concrete store, not the interface: `getBaseUrl()` — which is how the media base and
        // the shop link are built — is declared on the model and not on `StoreInterface`.
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getName')->willReturn('Acme Store');
        $store->method('getBaseUrl')->willReturnCallback(
            static fn (string $type = 'link'): string => $type === UrlInterface::URL_TYPE_MEDIA
                ? 'https://shop.test/media/'
                : 'https://shop.test/'
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return $storeManager;
    }

    /**
     * A block context carrying the two services these blocks read through `AbstractBlock` — the
     * store config and the store's clock. Everything else on it is untouched by the methods under
     * test, so the generated doubles stand.
     *
     * @param array<string, mixed> $config
     */
    private function blockContext(array $config, string $today = '2026-08-16', ?string $media = null): Context
    {
        $context = $this->createStub(Context::class);
        $context->method('getScopeConfig')->willReturn($this->scopeConfig($config));
        $context->method('getPageConfig')->willReturn($this->createStub(PageConfig::class));

        $localeDate = $this->createStub(TimezoneInterface::class);
        $localeDate->method('date')->willReturn(new \DateTime($today));
        $context->method('getLocaleDate')->willReturn($localeDate);

        $directory = $this->createStub(ReadInterface::class);
        $directory->method('isFile')->willReturn($media !== null);
        $directory->method('readFile')->willReturn((string) $media);
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directory);
        $context->method('getFilesystem')->willReturn($filesystem);

        return $context;
    }
}
