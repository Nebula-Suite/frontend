<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Payment\Api\Data\PaymentMethodInterface;
use Magento\Quote\Api\BillingAddressManagementInterface;
use Magento\Quote\Api\CartTotalRepositoryInterface;
use Magento\Quote\Api\CouponManagementInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Magento\Quote\Api\Data\ShippingMethodInterface;
use Magento\Quote\Api\Data\TotalsInterface;
use Magento\Quote\Api\ShipmentEstimationInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteAddressValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Checkout\Controller\Checkout\BillingInformation;
use Nebula\Checkout\Controller\Checkout\Coupon;
use Nebula\Checkout\Controller\Checkout\EstimateShipping;
use Nebula\Checkout\Controller\Checkout\ShippingInformation;
use Nebula\Checkout\Model\Checkout\PaymentDetailsSerializer;
use Nebula\Checkout\Model\Checkout\SavedAddressValidator;
use Nebula\Checkout\ViewModel\Price;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The three steps before the order: estimate shipping, save shipping, apply a discount.
 *
 * All three are the same shape — read the quote from the session, never from the client, wrap a
 * native service contract, answer JSON the Alpine summary re-renders from. That shape is what makes
 * the differences between them worth pinning, because two of the differences are almost certainly
 * unintentional:
 *
 *   - `EstimateShipping` catches `\Exception`; the other two catch `\Throwable`. A carrier extension
 *     raising a `TypeError` — the ordinary shape of a signature drift on PHP 8 — escapes this one
 *     and 500s a request the other two would have answered.
 *   - `EstimateShipping` answers `{rates: []}` with no `success` key at all, so the client tells
 *     "no rates for this address" from "the estimate blew up" by the presence of `error`.
 *
 * Both are pinned as they stand rather than changed. The rest is the money-adjacent detail: a
 * coupon's applied code comes back from the RECOLLECTED totals rather than from what was posted, a
 * saved shipping address is cloned into billing rather than shared, and a rate carrying an error
 * message is dropped rather than rendered as a choice.
 */
class CheckoutStepsTest extends TestCase
{
    /** @var array<int, \ArrayObject<string, mixed>> what each stateful address had set on it */
    private array $addressStates = [];

    /** @var list<array{0: string, 1: mixed}> */
    private array $calls = [];

    /** @var list<string> */
    private array $logged = [];

    // ── the coupon ─────────────────────────────────────────────────────────────────────────────

    public function testAnEmptyCartCannotTakeACoupon(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], items: 0);

        $this->assertFalse($result['success']);
        $this->assertTrue($result['cart_empty']);
        $this->assertSame([], $this->calls);
    }

    public function testACouponIsAppliedToTheQuoteInTheSession(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], quoteId: 55);

        $this->assertTrue($result['success']);
        $this->assertSame([['set', [55, 'SAVE10']]], $this->couponCalls());
    }

    /** Typed into a field, so it arrives with whatever the shopper's clipboard had around it. */
    public function testACouponCodeIsTrimmedBeforeItIsTried(): void
    {
        $this->coupon(['coupon_code' => "  SAVE10\n"]);

        $this->assertSame([['set', [12, 'SAVE10']]], $this->couponCalls());
    }

    #[DataProvider('emptyCouponProvider')]
    public function testApplyingNothingIsRefusedWithoutAskingTheQuote(mixed $code): void
    {
        $params = $code === null ? [] : ['coupon_code' => $code];

        $result = $this->coupon($params);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('discount code', (string) $result['error']);
        $this->assertSame([], $this->couponCalls());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyCouponProvider(): array
    {
        return [
            'absent' => [null],
            'empty' => [''],
            'whitespace' => ['   '],
        ];
    }

    /** Removing needs no code — the button that does it does not have a field attached. */
    public function testACouponCanBeRemovedWithoutOneBeingTyped(): void
    {
        $result = $this->coupon(['remove' => 1], quoteId: 55);

        $this->assertTrue($result['success']);
        $this->assertSame([['remove', [55]]], $this->couponCalls());
    }

    /**
     * Remove is `1` and nothing else. Every other value applies, which is the safe direction: the
     * worst case is a code that does not exist, not a discount silently dropped.
     */
    #[DataProvider('removeFlagProvider')]
    public function testOnlyAnExplicitOneRemovesTheCoupon(mixed $flag, string $expected): void
    {
        $params = ['coupon_code' => 'SAVE10'];
        if ($flag !== null) {
            $params['remove'] = $flag;
        }

        $this->coupon($params);

        $this->assertSame($expected, $this->couponCalls()[0][0]);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function removeFlagProvider(): array
    {
        return [
            'the number' => [1, 'remove'],
            'the string, as a form posts it' => ['1', 'remove'],
            'absent' => [null, 'set'],
            'zero' => [0, 'set'],
            'empty' => ['', 'set'],
            'some other number' => [2, 'set'],
        ];
    }

    /**
     * The applied code comes back from the recollected totals, not from what was posted. A rule can
     * accept a code and record a different one, and the summary has to show what is actually on the
     * quote.
     */
    public function testTheAppliedCodeIsReadBackFromTheQuoteRatherThanEchoed(): void
    {
        $result = $this->coupon(['coupon_code' => 'save10'], totals: ['coupon_code' => 'SAVE10']);

        $this->assertSame('SAVE10', $result['applied_code']);
    }

    /**
     * The totals are read AFTER the coupon is applied. Reading them first is the mistake that leaves
     * a shopper looking at a summary with no discount on it, having just been told the code worked —
     * and the next page load quietly corrects it, so it never reproduces for whoever is asked.
     */
    public function testTheTotalsComeFromAfterTheCouponWasApplied(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], totals: [
            'subtotal' => 100.0,
            'discount_amount' => -10.0,
            'grand_total' => 90.0,
        ]);

        $this->assertSame('€90.00', $result['totals']['grand_total']);
        $this->assertSame('€-10.00', $result['totals']['discount']);
    }

    public function testTheRecollectedTotalsComeBackFormatted(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], totals: [
            'subtotal' => 100.0,
            'discount_amount' => -10.0,
            'shipping_amount' => 4.95,
            'tax_amount' => 18.99,
            'grand_total' => 113.94,
        ]);

        $this->assertSame(
            [
                'subtotal' => '€100.00',
                'discount' => '€-10.00',
                'shipping' => '€4.95',
                'tax' => '€18.99',
                'grand_total' => '€113.94',
            ],
            $result['totals']
        );
    }

    /**
     * No discount is null rather than a formatted zero, so the summary can leave the row out — a
     * "Discount €0.00" line on an order with no discount reads as a discount that failed.
     */
    public function testNoDiscountIsNothingRatherThanAFormattedZero(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], totals: ['discount_amount' => 0.0]);

        $this->assertNull($result['totals']['discount']);
    }

    /**
     * An invalid code is the ordinary case — it is what most of these requests are — so the service's
     * own message is what comes back, and nothing is logged.
     */
    public function testARejectedCodeIsReportedInItsOwnWords(): void
    {
        $result = $this->coupon(
            ['coupon_code' => 'EXPIRED'],
            failure: new LocalizedException(new Phrase('The coupon code isn\'t valid. Verify the code and try again.'))
        );

        $this->assertFalse($result['success']);
        $this->assertSame('The coupon code isn\'t valid. Verify the code and try again.', (string) $result['error']);
        $this->assertSame([], $this->logged);
    }

    public function testAnUnexpectedCouponFailureIsLoggedAndAnsweredWithoutItsDetail(): void
    {
        $result = $this->coupon(['coupon_code' => 'SAVE10'], failure: new \RuntimeException('SQLSTATE[40001]: deadlock'));

        $this->assertFalse($result['success']);
        $this->assertSame('We could not apply that discount code.', (string) $result['error']);
        $this->assertStringNotContainsString('SQLSTATE', (string) $result['error']);
        $this->assertCount(1, $this->logged);
    }

    // ── estimating shipping ────────────────────────────────────────────────────────────────────

    /**
     * Nothing to ship, nothing to estimate — and no service call either, because
     * `estimateByExtendedAddress` on an empty or virtual quote is a round trip to be told what the
     * quote already said.
     */
    #[DataProvider('nothingToShipProvider')]
    public function testAQuoteWithNothingToShipIsAnsweredWithNoRates(int $items, bool $virtual): void
    {
        $result = $this->estimate(['country_id' => 'NL'], items: $items, virtual: $virtual);

        $this->assertSame(['rates' => []], $result);
        $this->assertSame([], $this->calls);
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function nothingToShipProvider(): array
    {
        return [
            'an empty cart' => [0, false],
            'a downloads-only order' => [2, true],
        ];
    }

    public function testTheAddressEstimatedIsTheOneThatWasPosted(): void
    {
        $this->estimate([
            'country_id' => 'NL',
            'region_id' => '15',
            'region' => 'Noord-Holland',
            'postcode' => '1012 AB',
            'city' => 'Amsterdam',
        ], quoteId: 55);

        [$cartId, $address] = $this->calls[0][1];
        $this->assertSame(55, $cartId);
        $this->assertSame('NL', $address->getCountryId());
        $this->assertSame(15, $address->getRegionId());
        $this->assertSame('Noord-Holland', $address->getRegion());
        $this->assertSame('1012 AB', $address->getPostcode());
        $this->assertSame('Amsterdam', $address->getCity());
    }

    /**
     * A country with no regions posts nothing for the region id, and a zero would be a lookup for a
     * region that does not exist rather than "no region".
     */
    #[DataProvider('absentRegionProvider')]
    public function testAnAbsentRegionIdIsNothingRatherThanZero(mixed $posted): void
    {
        $params = ['country_id' => 'GB'];
        if ($posted !== null) {
            $params['region_id'] = $posted;
        }

        $this->estimate($params);

        $this->assertNull($this->calls[0][1][1]->getRegionId());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function absentRegionProvider(): array
    {
        return [
            'absent' => [null],
            'empty' => [''],
            'zero' => ['0'],
            'not a number' => ['none'],
        ];
    }

    public function testEachRateComesBackWithWhatTheRadioNeeds(): void
    {
        $result = $this->estimate(['country_id' => 'NL'], rates: [
            ['carrier_code' => 'flatrate', 'method_code' => 'flatrate', 'carrier_title' => 'Flat Rate', 'method_title' => 'Fixed', 'amount' => 4.95],
        ]);

        $this->assertSame([[
            'carrier_code' => 'flatrate',
            'method_code' => 'flatrate',
            'carrier_title' => 'Flat Rate',
            'method_title' => 'Fixed',
            'amount' => 4.95,
            'amount_label' => '€4.95',
            'code' => 'flatrate_flatrate',
        ]], $result['rates']);
    }

    /**
     * A carrier that could not quote returns a method carrying an error message. Rendering it as a
     * choice offers a shipping method that cannot be selected — and Magento's own checkout drops it
     * for the same reason.
     */
    public function testARateThatCouldNotBeQuotedIsNotOffered(): void
    {
        $result = $this->estimate(['country_id' => 'NL'], rates: [
            ['carrier_code' => 'ups', 'method_code' => 'GND', 'error' => 'This shipping method is not available.'],
            ['carrier_code' => 'flatrate', 'method_code' => 'flatrate', 'amount' => 4.95],
        ]);

        $this->assertSame(['flatrate_flatrate'], array_column($result['rates'], 'code'));
    }

    /**
     * A failure is empty rates PLUS an `error` key. There is no `success` field on this endpoint, so
     * that key is the only thing separating "we asked and there is nothing for this address" from
     * "the estimate broke" — and the two mean different things to a shopper mid-checkout.
     */
    public function testAFailedEstimateIsEmptyRatesAndSaysSo(): void
    {
        $result = $this->estimate(['country_id' => 'NL'], failure: new \RuntimeException('carrier API timeout'));

        $this->assertSame([], $result['rates']);
        $this->assertStringContainsString('could not estimate shipping', (string) $result['error']);
        $this->assertCount(1, $this->logged);
    }

    public function testASuccessfulEstimateCarriesNoErrorKeyAtAll(): void
    {
        $result = $this->estimate(['country_id' => 'NL'], rates: []);

        $this->assertArrayNotHasKey('error', $result);
    }

    /**
     * **Pinned as it stands, and it is the odd one out.** This controller catches `\Exception`; the
     * other two catch `\Throwable`. A carrier extension raising a `TypeError` — the ordinary shape of
     * a signature drift on PHP 8 — escapes here and 500s a request its siblings would have answered
     * with empty rates. Recorded rather than changed: making the three consistent is a behaviour
     * change on a live checkout.
     */
    public function testAnErrorRatherThanAnExceptionIsNotContainedHere(): void
    {
        $this->expectException(\TypeError::class);

        $this->estimate(['country_id' => 'NL'], failure: new \TypeError('getAmount(): Return value must be of type float'));
    }

    // ── saving the shipping step ───────────────────────────────────────────────────────────────

    public function testAnEmptyCartCannotSaveShipping(): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'], items: 0);

        $this->assertFalse($result['success']);
        $this->assertTrue($result['cart_empty']);
        $this->assertSame([], $this->calls);
    }

    #[DataProvider('missingShippingMethodProvider')]
    public function testShippingWithNoMethodChosenIsRefused(array $params): void
    {
        $result = $this->shipping($params);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('select a shipping method', (string) $result['error']);
        $this->assertSame([], $this->calls);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function missingShippingMethodProvider(): array
    {
        return [
            'neither' => [[]],
            'no carrier' => [['method_code' => 'flatrate']],
            'no method' => [['carrier_code' => 'flatrate']],
            'an empty carrier' => [['carrier_code' => '', 'method_code' => 'flatrate']],
            'an empty method' => [['carrier_code' => 'flatrate', 'method_code' => '']],
        ];
    }

    public function testTheAddressAndTheChosenMethodAreSavedTogether(): void
    {
        $this->shipping([
            // Distinct on purpose: a carrier and a method that read the same ('flatrate_flatrate',
            // which is the commonest pair in Magento) cannot show the two being swapped.
            'carrier_code' => 'tablerate',
            'method_code' => 'bestway',
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'email' => 'ada@example.test',
            'street' => ['12 Marylebone Rd', 'Floor 2'],
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'country_id' => 'GB',
            'telephone' => '020 7946 0958',
            'company' => 'Analytical Engines Ltd',
        ], quoteId: 55);

        [$cartId, $information] = $this->calls[0][1];
        $this->assertSame(55, $cartId);
        $this->assertSame('tablerate', $information->getShippingCarrierCode());
        $this->assertSame('bestway', $information->getShippingMethodCode());

        $address = $information->getShippingAddress();
        $this->assertSame('Ada', $address->getFirstname());
        $this->assertSame(['12 Marylebone Rd', 'Floor 2'], $address->getStreet());
        $this->assertSame('GB', $address->getCountryId());
        $this->assertSame('Analytical Engines Ltd', $address->getCompany());
    }

    /**
     * A picked address-book entry goes by id and is never saved again; a new address is saved to
     * the book only when the shopper ticked the box.
     *
     * @param array<string, string> $params
     */
    #[DataProvider('addressBookProvider')]
    public function testTheAddressBookChoiceReachesTheQuoteAddress(array $params, ?int $customerAddressId, int $save): void
    {
        $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'] + $params);

        $address = $this->calls[0][1][1]->getShippingAddress();
        $this->assertSame($customerAddressId, $address->getCustomerAddressId());
        $this->assertSame($save, $address->getSaveInAddressBook());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: ?int, 2: int}>
     */
    public static function addressBookProvider(): array
    {
        return [
            'a saved address' => [['customer_address_id' => '3'], 3, 0],
            'a saved address with the box ticked anyway' => [['customer_address_id' => '3', 'save_in_address_book' => '1'], 3, 0],
            'a new address to save' => [['customer_address_id' => '', 'save_in_address_book' => '1'], null, 1],
            'a new address not to save' => [['save_in_address_book' => '0'], null, 0],
        ];
    }

    /**
     * An address id the customer does not own is refused in one message whether it exists or not,
     * so the answer never tells a shopper which ids are real.
     *
     * @param array<string, string> $params
     */
    #[DataProvider('foreignAddressProvider')]
    public function testShippingRefusesAnAddressIdTheCustomerDoesNotOwn(array $params, bool $loggedIn): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'] + $params, loggedIn: $loggedIn);

        $this->assertFalse($result['success']);
        $this->assertSame('Please choose one of your saved addresses.', (string) $result['error']);
        $this->assertSame([], $this->calls, 'Nothing is saved to the quote.');
    }

    /**
     * Billing is a **clone**, not the same object. They are the same values at this step and become
     * independent at the payment step, and sharing one object means the address the shopper edits
     * there changes the one already saved for shipping.
     */
    public function testBillingIsACopyOfTheShippingAddressRatherThanTheSameOne(): void
    {
        $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate', 'city' => 'London']);

        $information = $this->calls[0][1][1];
        $this->assertSame('London', $information->getBillingAddress()->getCity());
        $this->assertNotSame($information->getShippingAddress(), $information->getBillingAddress());
    }

    public function testBlankStreetLinesAreDroppedAndTheRestCloseUp(): void
    {
        $this->shipping([
            'carrier_code' => 'flatrate',
            'method_code' => 'flatrate',
            'street' => ['12 Marylebone Rd', '   ', 'Floor 2'],
        ]);

        $this->assertSame(['12 Marylebone Rd', 'Floor 2'], $this->calls[0][1][1]->getShippingAddress()->getStreet());
    }

    public function testAnEmptyStreetIsStillOneLine(): void
    {
        $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate', 'street' => ['', ' ']]);

        $this->assertSame([''], $this->calls[0][1][1]->getShippingAddress()->getStreet());
    }

    /**
     * The optional fields are null rather than an empty string when nothing was typed. An empty
     * email on an address is a value; a null is an absence, and only one of them survives validation.
     */
    #[DataProvider('optionalFieldProvider')]
    public function testAnOptionalFieldLeftBlankIsAbsentRatherThanEmpty(string $param, string $getter): void
    {
        $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate', $param => '']);

        $this->assertNull($this->calls[0][1][1]->getShippingAddress()->$getter());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function optionalFieldProvider(): array
    {
        return [
            'the email' => ['email', 'getEmail'],
            'the company' => ['company', 'getCompany'],
        ];
    }

    #[DataProvider('shippingRegionProvider')]
    public function testARegionIsSetOnlyWhenThereIsOne(mixed $regionId, mixed $region, ?int $expectedId, ?string $expected): void
    {
        $params = ['carrier_code' => 'flatrate', 'method_code' => 'flatrate'];
        if ($regionId !== null) {
            $params['region_id'] = $regionId;
        }
        if ($region !== null) {
            $params['region'] = $region;
        }

        $this->shipping($params);

        $address = $this->calls[0][1][1]->getShippingAddress();
        $this->assertSame($expectedId, $address->getRegionId());
        $this->assertSame($expected, $address->getRegion());
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed, 2: int|null, 3: string|null}>
     */
    public static function shippingRegionProvider(): array
    {
        return [
            'both given' => ['15', 'Noord-Holland', 15, 'Noord-Holland'],
            'a country with no regions' => [null, null, null, null],
            'a zero id, which is no region' => ['0', '', null, null],
            'a free-text region with no id' => ['0', 'Bavaria', null, 'Bavaria'],
        ];
    }

    /**
     * A shipping address saved as US / Michigan, then changed to a country without a region, must
     * clear the region: core merges the new address into the quote's, so a field left unset keeps
     * Michigan (#286).
     */
    public function testAnAddressWithoutARegionClearsTheQuotesOldOne(): void
    {
        $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate', 'country_id' => 'NL']);

        $address = $this->calls[0][1][1]->getShippingAddress();
        $this->assertTrue($this->wasSet($address, 'RegionId'), 'region_id is left to the quote');
        $this->assertTrue($this->wasSet($address, 'Region'), 'region is left to the quote');
        $this->assertNull($address->getRegionId());
        $this->assertNull($address->getRegion());
    }

    public function testThePayableMethodsComeBackForTheNextStep(): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'], methods: [
            ['code' => 'checkmo', 'title' => 'Check / Money order'],
            ['code' => 'mollie_methods_ideal', 'title' => 'iDEAL'],
        ]);

        $this->assertSame([
            ['code' => 'checkmo', 'title' => 'Check / Money order'],
            ['code' => 'mollie_methods_ideal', 'title' => 'iDEAL'],
        ], $result['payment_methods']);
    }

    public function testTheRefreshedTotalsComeBackFormatted(): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'], totals: [
            'subtotal' => 100.0,
            'discount_amount' => 0.0,
            'shipping_amount' => 4.95,
            'tax_amount' => 18.99,
            'grand_total' => 123.94,
        ]);

        $this->assertSame('€100.00', $result['totals']['subtotal']);
        $this->assertNull($result['totals']['discount']);
        $this->assertSame('€123.94', $result['totals']['grand_total']);
    }

    /** A service that returns no totals answers an empty object rather than one full of nulls. */
    public function testNoTotalsIsAnEmptySummaryRatherThanFormattedNothing(): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'], totals: null);

        $this->assertSame([], $result['totals']);
    }

    public function testAnAddressTheServiceRefusesIsReportedInItsOwnWords(): void
    {
        $result = $this->shipping(
            ['carrier_code' => 'flatrate', 'method_code' => 'flatrate'],
            failure: new LocalizedException(new Phrase('The shipping information was unable to be saved. Verify the input data and try again.'))
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('unable to be saved', (string) $result['error']);
        $this->assertSame([], $this->logged);
    }

    #[DataProvider('unexpectedShippingFailureProvider')]
    public function testAnUnexpectedShippingFailureIsLoggedAndAnsweredWithoutItsDetail(\Throwable $failure): void
    {
        $result = $this->shipping(['carrier_code' => 'flatrate', 'method_code' => 'flatrate'], failure: $failure);

        $this->assertFalse($result['success']);
        $this->assertSame('We could not save your shipping information.', (string) $result['error']);
        $this->assertCount(1, $this->logged);
    }

    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function unexpectedShippingFailureProvider(): array
    {
        return [
            'a carrier blew up' => [new \RuntimeException('UPS: account 1A2B3C suspended')],
            'a changed signature, which the estimate endpoint does not contain' => [new \TypeError('saveAddressInformation()')],
        ];
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $totals
     * @return array<string, mixed>
     */
    private function coupon(
        array $params,
        int $items = 2,
        int $quoteId = 12,
        array $totals = [],
        ?\Throwable $failure = null
    ): array {
        [$result, $captured] = $this->jsonResult();

        $management = $this->createStub(CouponManagementInterface::class);
        $management->method('set')->willReturnCallback(
            function (int $cartId, string $code) use ($failure): bool {
                $this->calls[] = ['set', [$cartId, $code]];
                if ($failure !== null) {
                    throw $failure;
                }

                return true;
            }
        );
        $management->method('remove')->willReturnCallback(
            function (int $cartId) use ($failure): bool {
                $this->calls[] = ['remove', [$cartId]];
                if ($failure !== null) {
                    throw $failure;
                }

                return true;
            }
        );

        // The repository recollects, so it answers differently before and after the coupon is
        // applied — which is the only way "the totals came back from after the change" can be told
        // from "they came back at all".
        $before = $this->totals(['subtotal' => 100.0, 'grand_total' => 100.0, 'coupon_code' => '']);
        $repository = $this->createStub(CartTotalRepositoryInterface::class);
        $repository->method('get')->willReturnCallback(
            fn (): TotalsInterface => $this->couponCalls() === [] ? $before : $this->totals($totals)
        );

        (new Coupon(
            $this->request($params),
            $result,
            $this->session($items, $quoteId),
            $management,
            $repository,
            $this->price(),
            $this->logger()
        ))->execute();

        return $captured();
    }

    // ── saving the billing step of a virtual quote ─────────────────────────────────────────────

    public function testAnEmptyCartCannotSaveBilling(): void
    {
        $result = $this->billing(['email' => 'ada@example.test'], items: 0);

        $this->assertFalse($result['success']);
        $this->assertTrue($result['cart_empty']);
        $this->assertSame([], $this->calls);
    }

    /** A quote with something to ship has to choose a method, so skipping the delivery step is refused. */
    public function testAQuoteWithSomethingToShipCannotSkipDelivery(): void
    {
        $result = $this->billing(['email' => 'ada@example.test'], virtual: false);

        $this->assertFalse($result['success']);
        $this->assertSame([], $this->calls);
    }

    /** A guest's order confirmation goes to this address, so an order must not be placed without one. */
    #[DataProvider('badGuestEmailProvider')]
    public function testAGuestWithoutAUsableEmailIsRefused(array $params): void
    {
        $result = $this->billing($params);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('valid email', (string) $result['error']);
        $this->assertSame([], $this->calls);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function badGuestEmailProvider(): array
    {
        return [
            'none' => [[]],
            'blank' => [['email' => '   ']],
            'not an address' => [['email' => 'ada']],
        ];
    }

    /**
     * A picked address-book entry must be the customer's own: an id that does not exist, belongs to
     * someone else, or comes from a guest is refused before the quote is touched, as shipping does.
     *
     * @param array<string, string> $params
     */
    #[DataProvider('foreignAddressProvider')]
    public function testBillingRefusesAnAddressIdTheCustomerDoesNotOwn(array $params, bool $loggedIn): void
    {
        $result = $this->billing($params + ['city' => 'London'], loggedIn: $loggedIn);

        $this->assertFalse($result['success']);
        $this->assertSame('Please choose one of your saved addresses.', (string) $result['error']);
        $this->assertSame([], $this->calls, 'Nothing is assigned to the quote.');
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: bool}>
     */
    public static function foreignAddressProvider(): array
    {
        return [
            'an id that does not exist' => [['customer_address_id' => '999999'], true],
            'another customer\'s address' => [['customer_address_id' => '2'], true],
            'a guest naming any address' => [['customer_address_id' => '1', 'email' => 'ada@example.test'], false],
        ];
    }

    public function testBillingAcceptsAnAddressIdTheCustomerOwns(): void
    {
        $result = $this->billing(['customer_address_id' => '3', 'city' => 'London'], loggedIn: true);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $this->calls[0][1][1]->getCustomerAddressId());
    }

    /** A signed-in customer has an email on the account, and the form does not ask for one. */
    public function testASignedInCustomerNeedsNoEmail(): void
    {
        $result = $this->billing(['city' => 'London'], loggedIn: true);

        $this->assertTrue($result['success']);
        $this->assertNull($this->calls[0][1][1]->getEmail());
    }

    /**
     * The guest email rides the billing address: with no customer email on the quote, that is where
     * Magento reads the order email from when it places the order.
     */
    public function testTheBillingAddressIsSavedWithTheGuestEmail(): void
    {
        $this->billing([
            'email' => ' ada@example.test ',
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'street' => ['12 Marylebone Rd', ''],
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'country_id' => 'GB',
            'telephone' => '020 7946 0958',
        ]);

        [$cartId, $address] = $this->calls[0][1];
        $this->assertSame(31, $cartId);
        $this->assertSame('ada@example.test', $address->getEmail());
        $this->assertSame('Ada', $address->getFirstname());
        $this->assertSame(['12 Marylebone Rd'], $address->getStreet());
        $this->assertSame('GB', $address->getCountryId());
        $this->assertSame(['payment', [31]], $this->calls[1]);
    }

    /**
     * A country with a region list needs its id, not only its name: the order is refused with
     * "regionId is required" otherwise (#281).
     */
    public function testTheBillingStepKeepsTheChosenRegionsId(): void
    {
        $this->billing(['email' => 'ada@example.test', 'country_id' => 'US', 'region_id' => '33', 'region' => 'Michigan']);

        $address = $this->calls[0][1][1];
        $this->assertSame(33, $address->getRegionId());
        $this->assertSame('Michigan', $address->getRegion());
    }

    /** The virtual quote's billing step clears an old region the same way (#286). */
    public function testTheBillingStepWithoutARegionClearsTheQuotesOldOne(): void
    {
        $this->billing(['email' => 'ada@example.test', 'country_id' => 'NL']);

        $address = $this->calls[0][1][1];
        $this->assertTrue($this->wasSet($address, 'RegionId'));
        $this->assertTrue($this->wasSet($address, 'Region'));
        $this->assertNull($address->getRegionId());
    }

    /** Nothing ships, so the summary gets no shipping line rather than a formatted zero. */
    public function testThePaymentStepGetsItsMethodsAndTotalsWithoutAShippingLine(): void
    {
        $result = $this->billing(
            ['email' => 'ada@example.test'],
            methods: [['code' => 'checkmo', 'title' => 'Check / Money order']],
            totals: ['subtotal' => 18.0, 'grand_total' => 18.0]
        );

        $this->assertTrue($result['success']);
        $this->assertSame([['code' => 'checkmo', 'title' => 'Check / Money order']], $result['payment_methods']);
        $this->assertSame('€18.00', $result['totals']['subtotal']);
        $this->assertSame('€18.00', $result['totals']['grand_total']);
        $this->assertNull($result['totals']['shipping']);
    }

    public function testAnAddressTheServiceRefusesIsReportedInItsOwnWordsOnBilling(): void
    {
        $result = $this->billing(
            ['email' => 'ada@example.test'],
            failure: new LocalizedException(new Phrase('"lastname" is required. Enter and try again.'))
        );

        $this->assertFalse($result['success']);
        $this->assertSame('"lastname" is required. Enter and try again.', (string) $result['error']);
    }

    public function testAnUnexpectedBillingFailureIsLoggedAndAnsweredWithoutItsDetail(): void
    {
        $result = $this->billing(['email' => 'ada@example.test'], failure: new \RuntimeException('SQLSTATE[HY000]'));

        $this->assertFalse($result['success']);
        $this->assertStringNotContainsString('SQLSTATE', (string) $result['error']);
        $this->assertStringContainsString('SQLSTATE', implode("\n", $this->logged));
    }

    /**
     * @param array<string, mixed> $params
     * @param list<array<string, mixed>> $rates
     * @return array<string, mixed>
     */
    private function estimate(
        array $params,
        int $items = 2,
        bool $virtual = false,
        int $quoteId = 12,
        array $rates = [],
        ?\Throwable $failure = null
    ): array {
        [$result, $captured] = $this->jsonResult();

        $estimation = $this->createStub(ShipmentEstimationInterface::class);
        $estimation->method('estimateByExtendedAddress')->willReturnCallback(
            function (int $cartId, AddressInterface $address) use ($failure, $rates): array {
                $this->calls[] = ['estimate', [$cartId, $address]];
                if ($failure !== null) {
                    throw $failure;
                }

                return array_map(fn (array $row): ShippingMethodInterface => $this->rate($row), $rates);
            }
        );

        (new EstimateShipping(
            $this->request($params),
            $result,
            $this->session($items, $quoteId, $virtual),
            $estimation,
            $this->addressFactory(),
            $this->price(),
            $this->logger()
        ))->execute();

        return $captured();
    }

    /**
     * @param array<string, mixed> $params
     * @param list<array{code: string, title: string}> $methods
     * @param array<string, mixed>|null $totals
     * @return array<string, mixed>
     */
    private function shipping(
        array $params,
        int $items = 2,
        int $quoteId = 12,
        array $methods = [],
        ?array $totals = [],
        ?\Throwable $failure = null,
        bool $loggedIn = true
    ): array {
        [$result, $captured] = $this->jsonResult();

        $details = $this->createStub(PaymentDetailsInterface::class);
        $details->method('getPaymentMethods')->willReturn(
            array_map(
                function (array $row): PaymentMethodInterface {
                    $method = $this->createStub(PaymentMethodInterface::class);
                    $method->method('getCode')->willReturn($row['code']);
                    $method->method('getTitle')->willReturn($row['title']);

                    return $method;
                },
                $methods
            )
        );
        $details->method('getTotals')->willReturn($totals === null ? null : $this->totals($totals));

        $management = $this->createStub(ShippingInformationManagementInterface::class);
        $management->method('saveAddressInformation')->willReturnCallback(
            function (int $cartId, ShippingInformationInterface $information) use ($failure, $details): PaymentDetailsInterface {
                $this->calls[] = ['save', [$cartId, $information]];
                if ($failure !== null) {
                    throw $failure;
                }

                return $details;
            }
        );

        (new ShippingInformation(
            $this->request($params),
            $result,
            $this->session($items, $quoteId),
            $management,
            $this->shippingInformationFactory(),
            $this->addressFactory(),
            new SavedAddressValidator($this->addressValidator($loggedIn)),
            new PaymentDetailsSerializer($this->price()),
            $this->logger()
        ))->execute();

        return $captured();
    }

    /**
     * @param array<string, mixed> $params
     * @param list<array{code: string, title: string}> $methods
     * @param array<string, mixed> $totals
     * @return array<string, mixed>
     */
    private function billing(
        array $params,
        int $items = 1,
        bool $virtual = true,
        bool $loggedIn = false,
        array $methods = [],
        array $totals = [],
        ?\Throwable $failure = null
    ): array {
        [$result, $captured] = $this->jsonResult();

        $details = $this->createStub(PaymentDetailsInterface::class);
        $details->method('getPaymentMethods')->willReturn(
            array_map(
                function (array $row): PaymentMethodInterface {
                    $method = $this->createStub(PaymentMethodInterface::class);
                    $method->method('getCode')->willReturn($row['code']);
                    $method->method('getTitle')->willReturn($row['title']);

                    return $method;
                },
                $methods
            )
        );
        $details->method('getTotals')->willReturn($this->totals($totals));

        $customerSession = $this->createStub(CustomerSession::class);
        $customerSession->method('isLoggedIn')->willReturn($loggedIn);

        $billing = $this->createStub(BillingAddressManagementInterface::class);
        $billing->method('assign')->willReturnCallback(
            function (int $cartId, AddressInterface $address) use ($failure): int {
                $this->calls[] = ['assign', [$cartId, $address]];
                if ($failure !== null) {
                    throw $failure;
                }

                return 1;
            }
        );
        $payment = $this->createStub(PaymentInformationManagementInterface::class);
        $payment->method('getPaymentInformation')->willReturnCallback(
            function (int $cartId) use ($details): PaymentDetailsInterface {
                $this->calls[] = ['payment', [$cartId]];

                return $details;
            }
        );

        (new BillingInformation(
            $this->request($params),
            $result,
            $this->session($items, 31, $virtual),
            $customerSession,
            $billing,
            $payment,
            $this->addressFactory(),
            new SavedAddressValidator($this->addressValidator($loggedIn)),
            new PaymentDetailsSerializer($this->price()),
            $this->logger()
        ))->execute();

        return $captured();
    }

    /**
     * @return list<array{0: string, 1: array<int, mixed>}>
     */
    private function couponCalls(): array
    {
        return array_values(array_filter($this->calls, static fn (array $c): bool => in_array($c[0], ['set', 'remove'], true)));
    }

    /**
     * @return array{0: ResultFactory, 1: callable(): array<string, mixed>}
     */
    private function jsonResult(): array
    {
        $captured = [];

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(
            function (array $data) use (&$captured, $json): Json {
                $captured = $data;

                return $json;
            }
        );
        $factory = $this->createStub(ResultFactory::class);
        $factory->method('create')->willReturn($json);

        // A closure that keeps the REFERENCE: an arrow function would capture `$captured` by value,
        // which is the empty array it holds before the controller runs.
        return [$factory, static function () use (&$captured): array {
            return $captured;
        }];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function request(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        return $request;
    }

    private function session(int $items, int $quoteId, bool $virtual = false): CheckoutSession
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemsCount')->willReturn($items);
        $quote->method('getId')->willReturn($quoteId);
        $quote->method('isVirtual')->willReturn($virtual);

        $session = $this->createStub(CheckoutSession::class);
        $session->method('getQuote')->willReturn($quote);

        return $session;
    }

    /** A currency format that is obviously a format, so an unformatted amount reads as a bug. */
    private function price(): Price
    {
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn (float $amount): string => '€' . number_format($amount, 2, '.', '')
        );

        return new Price($currency);
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->logged[] = (string) $message;
            }
        );

        return $logger;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function totals(array $values): TotalsInterface
    {
        $totals = $this->createStub(TotalsInterface::class);
        foreach (
            [
            'getSubtotal' => 'subtotal',
            'getDiscountAmount' => 'discount_amount',
            'getShippingAmount' => 'shipping_amount',
            'getTaxAmount' => 'tax_amount',
            'getGrandTotal' => 'grand_total',
            'getCouponCode' => 'coupon_code',
            ] as $method => $key
        ) {
            $totals->method($method)->willReturn($values[$key] ?? ($key === 'coupon_code' ? '' : 0.0));
        }

        return $totals;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rate(array $row): ShippingMethodInterface
    {
        $rate = $this->createStub(ShippingMethodInterface::class);
        $rate->method('getErrorMessage')->willReturn($row['error'] ?? null);
        $rate->method('getCarrierCode')->willReturn($row['carrier_code'] ?? '');
        $rate->method('getMethodCode')->willReturn($row['method_code'] ?? '');
        $rate->method('getCarrierTitle')->willReturn($row['carrier_title'] ?? '');
        $rate->method('getMethodTitle')->willReturn($row['method_title'] ?? '');
        $rate->method('getAmount')->willReturn($row['amount'] ?? 0.0);

        return $rate;
    }

    private function addressFactory(): AddressInterfaceFactory
    {
        $factory = $this->createStub(AddressInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn (): AddressInterface => $this->statefulAddress());

        return $factory;
    }

    /**
     * An address that remembers what was set on it — the point of both builders is what they put on
     * one, and a plain stub answers its getters from the test rather than from the code under test.
     */
    private function statefulAddress(): AddressInterface
    {
        $state = new \ArrayObject();

        $address = $this->createStub(AddressInterface::class);
        $this->addressStates[spl_object_id($address)] = $state;
        foreach (
            [
            'Firstname', 'Lastname', 'Email', 'Street', 'City', 'Postcode',
            'CountryId', 'Telephone', 'Company', 'RegionId', 'Region', 'CustomerAddressId', 'SaveInAddressBook',
            ] as $field
        ) {
            $address->method('set' . $field)->willReturnCallback(
                static function (mixed $value) use ($state, $field, $address): AddressInterface {
                    $state[$field] = $value;

                    return $address;
                }
            );
            $address->method('get' . $field)->willReturnCallback(
                static fn (): mixed => $state[$field] ?? null
            );
        }

        return $address;
    }

    /**
     * Whether the code set a field at all, null included. Core merges a posted address into the
     * quote's existing one key by key, so a field never set keeps the quote's old value (#286).
     */
    private function wasSet(AddressInterface $address, string $field): bool
    {
        return isset($this->addressStates[spl_object_id($address)])
            && $this->addressStates[spl_object_id($address)]->offsetExists($field);
    }

    /**
     * Core's validator in miniature: a signed-in customer owns addresses 1, 3 and 4, a guest none;
     * address 2 is someone else's and any other id does not exist, each refused in core's own words.
     *
     * @param bool $loggedIn whether the cart belongs to a signed-in customer
     * @return QuoteAddressValidator
     */
    private function addressValidator(bool $loggedIn): QuoteAddressValidator
    {
        $validator = $this->createStub(QuoteAddressValidator::class);
        $validator->method('validateForCart')->willReturnCallback(
            static function (mixed $cart, AddressInterface $address) use ($loggedIn): void {
                $id = $address->getCustomerAddressId();
                if (!$id) {
                    return;
                }
                if ($loggedIn && !in_array($id, [1, 2, 3, 4], true)) {
                    throw new NoSuchEntityException(new Phrase('No such entity with %1 = %2', ['addressId', $id]));
                }
                if (!$loggedIn || !in_array($id, [1, 3, 4], true)) {
                    throw new NoSuchEntityException(new Phrase('Invalid customer address id %1', [$id]));
                }
            }
        );

        return $validator;
    }

    private function shippingInformationFactory(): ShippingInformationInterfaceFactory
    {
        $factory = $this->createStub(ShippingInformationInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(
            function (): ShippingInformationInterface {
                $state = new \ArrayObject();

                $information = $this->createStub(ShippingInformationInterface::class);
                foreach (['ShippingAddress', 'BillingAddress', 'ShippingCarrierCode', 'ShippingMethodCode'] as $field) {
                    $information->method('set' . $field)->willReturnCallback(
                        static function (mixed $value) use ($state, $field, $information): ShippingInformationInterface {
                            $state[$field] = $value;

                            return $information;
                        }
                    );
                    $information->method('get' . $field)->willReturnCallback(
                        static fn (): mixed => $state[$field] ?? null
                    );
                }

                return $information;
            }
        );

        return $factory;
    }
}
