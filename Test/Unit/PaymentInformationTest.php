<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\UrlInterface;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\QuoteAddressValidator;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Checkout\Api\V1\CheckoutRedirectResolverInterface;
use Nebula\Checkout\Model\Checkout\ReCaptchaValidator;
use Nebula\Checkout\Model\Checkout\SavedAddressValidator;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * Place the order. The one endpoint in this stack where getting it wrong costs money.
 *
 * Three things happen here and each fails differently.
 *
 * **The refusals come before the order.** An empty cart, a missing method and a failed reCAPTCHA all
 * answer without calling `savePaymentInformationAndPlaceOrder`, and the order in which they are
 * checked is the order in which a shopper meets them. A guard that runs after the placement is not
 * a guard.
 *
 * **The payment is built generically.** No method code is switched on anywhere — the whole point, so
 * a gateway that plugs into Magento's payment config works with nothing here. That puts the weight
 * on the pass-through being faithful: `additional_data` is the gateway's own payload (a Mollie
 * issuer, a hosted token) and reshaping it silently breaks one gateway and not the others. Accepted
 * agreement ids ride the extension attributes, and the plugin that enforces them reads nothing else,
 * so dropping them turns a legally required tick-box into decoration.
 *
 * **The redirect is resolved after the order exists.** Four mechanisms in a fixed order, and the
 * last one is the native success page. Anything that throws while working that out must still land
 * the shopper somewhere: the order has been placed and the money may already be taken, so a failure
 * here is a redirect problem, never an order problem.
 */
class PaymentInformationTest extends TestCase
{
    /** @var array<int, \ArrayObject<string, mixed>> what each stateful address had set on it */
    private array $addressStates = [];

    private const REDIRECT_MAP_PATH = 'nebula_checkout/payment/gateway_redirect_map';

    /** @var list<array{0: int, 1: PaymentInterface, 2: AddressInterface}> */
    private array $placed = [];

    /** @var list<string> */
    private array $logged = [];

    /** @var list<object> what was handed back to `setExtensionAttributes()` */
    private array $extensionsSetBack = [];

    // ── what is refused, and before what ────────────────────────────────────────────────────────

    public function testAnEmptyCartIsRefusedAndSaysSoInItsOwnField(): void
    {
        $result = $this->execute(['method' => 'checkmo'], items: 0);

        $this->assertFalse($result['success']);
        $this->assertTrue($result['cart_empty'], 'The page shows a different screen for this, not a toast.');
        $this->assertSame([], $this->placed);
    }

    #[DataProvider('missingMethodProvider')]
    public function testAnOrderWithNoPaymentMethodIsRefused(mixed $method): void
    {
        $params = $method === null ? [] : ['method' => $method];

        $result = $this->execute($params);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('select a payment method', (string) $result['error']);
        $this->assertSame([], $this->placed);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function missingMethodProvider(): array
    {
        return [
            'absent' => [null],
            'empty' => [''],
        ];
    }

    /**
     * The reCAPTCHA refusal, and the thing that makes it worth having: no order is placed. A guard
     * that answered after the placement would reject the response to an order the shopper has
     * already paid for.
     */
    public function testAFailedReCaptchaStopsTheOrderBeingPlacedAtAll(): void
    {
        $result = $this->execute(['method' => 'checkmo'], captchaValid: false);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('reCAPTCHA', (string) $result['error']);
        $this->assertSame([], $this->placed);
    }

    /** An empty cart is answered before reCAPTCHA is even asked — the cheap check comes first. */
    public function testAnEmptyCartIsAnsweredWithoutAskingAnythingElse(): void
    {
        $asked = [];

        $this->execute([], items: 0, onCaptcha: static function () use (&$asked): void {
            $asked[] = 'captcha';
        });

        $this->assertSame([], $asked);
    }

    // ── the order itself ───────────────────────────────────────────────────────────────────────

    public function testAPlacedOrderIsAnsweredWithItsIdAndWhereToGoNext(): void
    {
        $result = $this->execute(['method' => 'checkmo'], orderId: 4711);

        $this->assertSame(true, $result['success']);
        $this->assertSame(4711, $result['order_id']);
        $this->assertSame('https://shop.test/checkout/onepage/success', $result['redirect_url']);
    }

    public function testTheQuoteBeingPlacedIsTheOneInTheSession(): void
    {
        $this->execute(['method' => 'checkmo'], quoteId: 88);

        $this->assertSame(88, $this->placed[0][0]);
    }

    /**
     * A message the shopper can act on — "this coupon has expired", "that card was declined" — is
     * its own message, and is not logged: an expected refusal is not an incident.
     */
    public function testAMessageMeantForTheShopperIsPassedThrough(): void
    {
        $result = $this->execute(
            ['method' => 'checkmo'],
            failure: new LocalizedException(new Phrase('Please check the shipping address information.'))
        );

        $this->assertFalse($result['success']);
        $this->assertSame('Please check the shipping address information.', (string) $result['error']);
        $this->assertSame([], $this->logged);
    }

    /**
     * Anything else is one sentence for the shopper and the detail in the log. A gateway's internal
     * error carries API keys, endpoints and order internals, and it is being rendered on a public
     * checkout page.
     */
    #[DataProvider('unexpectedFailureProvider')]
    public function testAnUnexpectedFailureIsLoggedAndAnsweredWithoutItsDetail(\Throwable $failure): void
    {
        $result = $this->execute(['method' => 'checkmo'], failure: $failure);

        $this->assertFalse($result['success']);
        $this->assertSame('We could not place your order.', (string) $result['error']);
        $this->assertStringNotContainsString('sk_live', (string) $result['error']);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('place-order failed', $this->logged[0]);
    }

    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function unexpectedFailureProvider(): array
    {
        return [
            'a gateway blew up' => [new \RuntimeException('Stripe: invalid api key sk_live_abc123')],
            'a changed signature' => [new \TypeError('savePaymentInformationAndPlaceOrder(): Argument #2')],
            'a database error' => [new \PDOException('SQLSTATE[40001]: deadlock')],
        ];
    }

    // ── the payment, built without knowing the gateway ─────────────────────────────────────────

    public function testTheChosenMethodIsWhatIsPlaced(): void
    {
        $this->execute(['method' => 'mollie_methods_ideal']);

        $this->assertSame('mollie_methods_ideal', $this->placed[0][1]->getMethod());
    }

    /**
     * The gateway's own payload, passed through as it arrived. Nothing here knows what a Mollie
     * issuer or a hosted card token looks like, and reshaping it would break one gateway silently
     * while every other one kept working.
     */
    public function testGatewaySpecificDataIsPassedThroughUnchanged(): void
    {
        $additional = ['issuer' => 'ideal_INGBNL2A', 'card_token' => 'tok_9f2', 'nested' => ['a' => 1]];

        $this->execute(['method' => 'mollie_methods_ideal', 'additional_data' => $additional]);

        $this->assertSame($additional, $this->placed[0][1]->getAdditionalData());
    }

    public function testNoGatewayDataIsSentWhenNoneWasPosted(): void
    {
        $this->execute(['method' => 'checkmo']);

        $this->assertNull($this->placed[0][1]->getAdditionalData());
    }

    #[DataProvider('poNumberProvider')]
    public function testThePurchaseOrderNumberIsSetOnlyWhenOneWasGiven(mixed $posted, ?string $expected): void
    {
        $params = ['method' => 'checkmo'];
        if ($posted !== null) {
            $params['po_number'] = $posted;
        }

        $this->execute($params);

        $this->assertSame($expected, $this->placed[0][1]->getPoNumber());
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function poNumberProvider(): array
    {
        return [
            'a number' => ['PO-2026-118', 'PO-2026-118'],
            'absent' => [null, null],
            'empty, which a cleared field posts' => ['', null],
        ];
    }

    /**
     * The accepted terms. The plugin that enforces checkout agreements reads these and nothing else,
     * so losing them turns a legally required tick-box into decoration — and the order still places.
     */
    public function testAcceptedAgreementsRideTheExtensionAttributes(): void
    {
        $this->execute(['method' => 'checkmo', 'agreement_ids' => ['3', 7, '11']]);

        $this->assertSame([3, 7, 11], $this->placed[0][1]->getExtensionAttributes()->getAgreementIds());
    }

    /**
     * And they are set BACK onto the payment. Reading the attributes, writing to them and never
     * returning them happens to work on a payment whose getter hands out the same object every
     * time, and does not on one that builds a fresh set per call — which is what Magento's own
     * generated extension attributes do.
     */
    public function testTheExtensionAttributesAreReturnedToThePayment(): void
    {
        $this->execute(['method' => 'checkmo', 'agreement_ids' => ['3']]);

        $this->assertSame(
            [$this->placed[0][1]->getExtensionAttributes()],
            $this->extensionsSetBack
        );
    }

    /**
     * A checkbox posts something that is not an id when it is unticked, and a zero id matches no
     * agreement. Both are dropped rather than sent, because an id of 0 is a lookup that quietly
     * finds nothing.
     */
    public function testValuesThatAreNotAgreementIdsAreDropped(): void
    {
        $this->execute(['method' => 'checkmo', 'agreement_ids' => ['3', '', 'on', '0', null]]);

        $this->assertSame([3], $this->placed[0][1]->getExtensionAttributes()->getAgreementIds());
    }

    #[DataProvider('noAgreementsProvider')]
    public function testNoAgreementIdsAreSetWhenNothingWasAccepted(mixed $posted): void
    {
        $params = ['method' => 'checkmo'];
        if ($posted !== null) {
            $params['agreement_ids'] = $posted;
        }

        $this->execute($params);

        $this->assertNull($this->placed[0][1]->getExtensionAttributes()->getAgreementIds());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noAgreementsProvider(): array
    {
        return [
            'agreements are switched off' => [null],
            'an empty list' => [[]],
            'a list of nothing usable' => [['', '0']],
        ];
    }

    // ── the billing address ────────────────────────────────────────────────────────────────────

    /**
     * "Same as shipping" is copied rather than reused. Magento only sets a billing address at the
     * payment step, so there is nothing on the quote to point at — and this is the default, so it
     * is the path most orders take.
     */
    public function testSameAsShippingCopiesTheShippingAddress(): void
    {
        $this->execute(['method' => 'checkmo', 'billing_same' => 1]);

        $billing = $this->placed[0][2];
        $this->assertSame('Ada', $billing->getFirstname());
        $this->assertSame('Lovelace', $billing->getLastname());
        $this->assertSame(['12 Marylebone Rd', 'Floor 2'], $billing->getStreet());
        $this->assertSame('London', $billing->getCity());
        $this->assertSame('NW1 5LS', $billing->getPostcode());
        $this->assertSame('GB', $billing->getCountryId());
        $this->assertSame('020 7946 0958', $billing->getTelephone());
        $this->assertSame('Analytical Engines Ltd', $billing->getCompany());
    }

    /**
     * A virtual quote has no shipping address to copy. Its billing address was saved at the first
     * step, together with the guest email Magento reads the order email from, so that one is kept.
     */
    public function testAVirtualQuoteKeepsTheBillingAddressItAlreadyHas(): void
    {
        $this->execute(['method' => 'checkmo'], virtual: true);

        $this->assertSame('Grace', $this->placed[0][2]->getFirstname());
        $this->assertSame('grace@example.test', $this->placed[0][2]->getEmail());
    }

    /** It is the default, so a request that says nothing about billing gets the shipping address. */
    public function testBillingDefaultsToTheShippingAddress(): void
    {
        $this->execute(['method' => 'checkmo']);

        $this->assertSame('Ada', $this->placed[0][2]->getFirstname());
    }

    /**
     * A region is only set when the shipping address has one. Sending an empty region id for a
     * country that has no regions is a validation failure on an order that was otherwise fine.
     */
    public function testARegionIsCopiedOnlyWhenTheShippingAddressHasOne(): void
    {
        $this->execute(['method' => 'checkmo'], shippingOverrides: ['region_id' => null, 'region' => null]);

        $this->assertNull($this->placed[0][2]->getRegionId());
        $this->assertNull($this->placed[0][2]->getRegion());
    }

    public function testARegionIsCopiedWhenItIsThere(): void
    {
        $this->execute(['method' => 'checkmo'], shippingOverrides: ['region_id' => 43, 'region' => 'Greater London']);

        $this->assertSame(43, $this->placed[0][2]->getRegionId());
        $this->assertSame('Greater London', $this->placed[0][2]->getRegion());
    }

    public function testADistinctBillingAddressIsBuiltFromWhatWasPosted(): void
    {
        $this->execute([
            'method' => 'checkmo',
            'billing_same' => 0,
            'billing_firstname' => 'Grace',
            'billing_lastname' => 'Hopper',
            'billing_street' => ['1 Navy Yard', '  ', 'Suite 9'],
            'billing_city' => 'Arlington',
            'billing_postcode' => '22202',
            'billing_country_id' => 'US',
            'billing_telephone' => '+1 703 555 0102',
            'billing_region' => 'Virginia',
        ]);

        $billing = $this->placed[0][2];
        $this->assertSame('Grace', $billing->getFirstname());
        $this->assertSame('Hopper', $billing->getLastname());
        $this->assertSame('Arlington', $billing->getCity());
        $this->assertSame('Virginia', $billing->getRegion());
        $this->assertSame(
            ['1 Navy Yard', 'Suite 9'],
            $billing->getStreet(),
            'Blank lines are dropped and the rest close up, or line 2 is empty and line 3 is not.'
        );
    }

    /**
     * A picked billing address must be the customer's own: an unknown or foreign id is refused and no
     * order is placed, as shipping refuses it.
     */
    #[DataProvider('foreignAddressProvider')]
    public function testADistinctBillingAddressIdTheCustomerDoesNotOwnIsRefused(string $id): void
    {
        $result = $this->execute(['method' => 'checkmo', 'billing_same' => 0, 'billing_customer_address_id' => $id]);

        $this->assertFalse($result['success']);
        $this->assertSame('Please choose one of your saved addresses.', (string) $result['error']);
        $this->assertSame([], $this->placed);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function foreignAddressProvider(): array
    {
        return [
            'an id that does not exist' => ['999999'],
            'another customer\'s address' => ['2'],
        ];
    }

    public function testADistinctBillingAddressIdTheCustomerOwnsIsPlaced(): void
    {
        $result = $this->execute(['method' => 'checkmo', 'billing_same' => 0, 'billing_customer_address_id' => '3']);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $this->placed[0][2]->getCustomerAddressId());
    }

    /** A street with nothing in it is one empty line, because the setter will not take an empty list. */
    public function testAnEmptyStreetIsStillOneLine(): void
    {
        $this->execute(['method' => 'checkmo', 'billing_same' => 0, 'billing_street' => ['', '   ']]);

        $this->assertSame([''], $this->placed[0][2]->getStreet());
    }

    /** A separate billing address in a country with a region list keeps the chosen region's id (#281). */
    public function testASeparateBillingAddressKeepsTheChosenRegionsId(): void
    {
        $this->execute([
            'method' => 'checkmo',
            'billing_same' => 0,
            'billing_country_id' => 'US',
            'billing_region_id' => '61',
            'billing_region' => 'Virginia',
        ]);

        $this->assertSame(61, $this->placed[0][2]->getRegionId());
        $this->assertSame('Virginia', $this->placed[0][2]->getRegion());
    }

    /** A separate billing address without a region clears the quote's old one (#286). */
    public function testASeparateBillingAddressWithoutARegionClearsTheQuotesOldOne(): void
    {
        $this->execute(['method' => 'checkmo', 'billing_same' => 0, 'billing_country_id' => 'NL']);

        $billing = $this->placed[0][2];
        $this->assertTrue($this->wasSet($billing, 'RegionId'));
        $this->assertTrue($this->wasSet($billing, 'Region'));
        $this->assertNull($billing->getRegionId());
    }

    /** Billing copied from a shipping address without a region clears the old one too (#286). */
    public function testBillingCopiedFromARegionlessShippingAddressClearsTheQuotesOldOne(): void
    {
        $this->execute(['method' => 'checkmo'], shippingOverrides: ['region_id' => null, 'region' => null]);

        $billing = $this->placed[0][2];
        $this->assertTrue($this->wasSet($billing, 'RegionId'));
        $this->assertTrue($this->wasSet($billing, 'Region'));
    }

    public function testNoRegionIsSetWhenTheShopperDidNotGiveOne(): void
    {
        $this->execute(['method' => 'checkmo', 'billing_same' => 0, 'billing_region' => '']);

        $this->assertNull($this->placed[0][2]->getRegion());
    }

    // ── where the shopper goes next ────────────────────────────────────────────────────────────

    /**
     * A resolver wins, because it is the only mechanism that can answer a target that differs per
     * order — Mollie's payment token being the case it exists for.
     */
    public function testAResolverBeatsEveryOtherMechanism(): void
    {
        $result = $this->execute(
            ['method' => 'mollie_methods_ideal'],
            resolvers: [$this->resolver('https://mollie.test/pay/tr_abc')],
            gatewayUrl: 'https://gateway.test/static',
            redirectMap: ['mollie_methods_ideal' => 'mollie/checkout/redirect']
        );

        $this->assertSame('https://mollie.test/pay/tr_abc', $result['redirect_url']);
    }

    /** Resolvers are asked in order and the first real answer wins; the rest are not consulted. */
    public function testResolversAreAskedInOrderUntilOneAnswers(): void
    {
        $asked = [];
        $result = $this->execute(
            ['method' => 'checkmo'],
            resolvers: [
                $this->resolver(null, 'first', $asked),
                $this->resolver('https://second.test/pay', 'second', $asked),
                $this->resolver('https://third.test/pay', 'third', $asked),
            ]
        );

        $this->assertSame('https://second.test/pay', $result['redirect_url']);
        $this->assertSame(['first', 'second'], $asked);
    }

    /** An empty string is not an answer. A resolver that returns one has not resolved anything. */
    public function testAResolverThatAnswersWithNothingIsSkipped(): void
    {
        $result = $this->execute(['method' => 'checkmo'], resolvers: [$this->resolver('')], gatewayUrl: 'https://gateway.test/pay');

        $this->assertSame('https://gateway.test/pay', $result['redirect_url']);
    }

    public function testTheGatewaysOwnConfiguredUrlComesNext(): void
    {
        $result = $this->execute(
            ['method' => 'paypal_express'],
            gatewayUrl: 'https://gateway.test/pay',
            redirectMap: ['paypal_express' => 'paypal/express/start']
        );

        $this->assertSame('https://gateway.test/pay', $result['redirect_url']);
    }

    public function testTheConfiguredRouteMapComesAfterThat(): void
    {
        $result = $this->execute(['method' => 'paypal_express'], redirectMap: ['paypal_express' => 'paypal/express/start']);

        $this->assertSame('https://shop.test/paypal/express/start', $result['redirect_url']);
    }

    /**
     * The admin textarea overrides the di.xml defaults, because it exists for the gateway whose
     * default is wrong on this store.
     */
    public function testTheAdminMapOverridesTheShippedOne(): void
    {
        $result = $this->execute(
            ['method' => 'paypal_express'],
            redirectMap: ['paypal_express' => 'paypal/express/start'],
            adminMap: "paypal_express=custom/paypal/start\n"
        );

        $this->assertSame('https://shop.test/custom/paypal/start', $result['redirect_url']);
    }

    /**
     * A cleared line does not shadow the shipped default. `paypal_express=` with nothing after it is
     * what a merchant leaves behind when they delete a route they had overridden, and taking it as a
     * mapping to nowhere would silently drop the gateway's own route.
     */
    public function testAClearedAdminEntryLeavesTheShippedRouteStanding(): void
    {
        $result = $this->execute(
            ['method' => 'paypal_express'],
            redirectMap: ['paypal_express' => 'paypal/express/start'],
            adminMap: "paypal_express=\n"
        );

        $this->assertSame('https://shop.test/paypal/express/start', $result['redirect_url']);
    }

    /** And it adds gateways the shipped map has never heard of. */
    public function testTheAdminMapAddsGatewaysOfItsOwn(): void
    {
        $result = $this->execute(['method' => 'obscure_psp'], adminMap: 'obscure_psp=obscure/checkout/start');

        $this->assertSame('https://shop.test/obscure/checkout/start', $result['redirect_url']);
    }

    /**
     * A textarea is typed by hand, so most of what it can contain is not a mapping. Every one of
     * these is skipped rather than producing a route of `''` — which would send the shopper to the
     * store root instead of the success page.
     *
     * @param string $configured
     */
    #[DataProvider('adminMapProvider')]
    public function testTheAdminMapIgnoresWhatIsNotAMapping(string $configured, string $expected): void
    {
        $result = $this->execute(['method' => 'obscure_psp'], adminMap: $configured);

        $this->assertSame($expected, $result['redirect_url']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function adminMapProvider(): array
    {
        $success = 'https://shop.test/checkout/onepage/success';

        return [
            'a blank line between entries' => ["\n\nobscure_psp=a/b/c\n\n", 'https://shop.test/a/b/c'],
            'padding around both halves' => ['  obscure_psp  =  a/b/c  ', 'https://shop.test/a/b/c'],
            'windows line endings' => ["other=x/y/z\r\nobscure_psp=a/b/c\r\n", 'https://shop.test/a/b/c'],
            'a route containing an equals sign' => ['obscure_psp=a/b?c=d', 'https://shop.test/a/b?c=d'],
            'a line with no equals sign' => ['obscure_psp', $success],
            'a code with no route' => ['obscure_psp=', $success],
            'a route with no code' => ['=a/b/c', $success],
            'a comment someone left' => ['# obscure_psp=a/b/c', $success],
            'nothing configured at all' => ['', $success],
        ];
    }

    public function testTheSuccessPageIsWhereItEndsUpWhenNothingElseApplies(): void
    {
        $result = $this->execute(['method' => 'checkmo']);

        $this->assertSame('https://shop.test/checkout/onepage/success', $result['redirect_url']);
    }

    /**
     * The order has been placed and the money may already be taken. A failure while working out the
     * redirect is a redirect problem, so it is logged and the shopper still lands on the success
     * page — the alternative is an order that exists and a shopper looking at an error.
     */
    #[DataProvider('redirectFailureProvider')]
    public function testAFailureResolvingTheRedirectNeverLosesThePlacedOrder(string $stage): void
    {
        $failure = new \RuntimeException('the order table is locked');
        $result = $this->execute(
            ['method' => 'checkmo'],
            orderId: 4711,
            orderFailure: $stage === 'load' ? $failure : null,
            resolvers: $stage === 'resolver' ? [$this->resolverThatThrows($failure)] : []
        );

        $this->assertTrue($result['success'], 'The order was placed; nothing after it may change that.');
        $this->assertSame(4711, $result['order_id']);
        $this->assertSame('https://shop.test/checkout/onepage/success', $result['redirect_url']);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('redirect resolution failed', $this->logged[0]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function redirectFailureProvider(): array
    {
        return [
            'the order cannot be loaded back' => ['load'],
            'a resolver throws' => ['resolver'],
        ];
    }

    /**
     * An order with no payment on it lands on the success page BY THE GUARD, not by falling into the
     * catch. Both routes end in the same URL, so the log line is the only thing that tells them
     * apart — and an install where every order logs a redirect failure has a real problem hidden
     * behind a page that looks fine.
     */
    public function testAnOrderWithNoPaymentLandsOnSuccessWithoutFailingOnTheWay(): void
    {
        $result = $this->execute(['method' => 'checkmo'], hasPayment: false);

        $this->assertSame('https://shop.test/checkout/onepage/success', $result['redirect_url']);
        $this->assertSame([], $this->logged, 'Nothing went wrong; there was simply no payment to ask.');
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $params
     * @param list<CheckoutRedirectResolverInterface> $resolvers
     * @param array<string, string> $redirectMap
     * @param array<string, mixed> $shippingOverrides
     * @return array<string, mixed>
     */
    private function execute(
        array $params,
        int $items = 2,
        int $quoteId = 12,
        int $orderId = 4711,
        bool $captchaValid = true,
        ?callable $onCaptcha = null,
        ?\Throwable $failure = null,
        ?\Throwable $orderFailure = null,
        array $resolvers = [],
        array $redirectMap = [],
        string $adminMap = '',
        string $gatewayUrl = '',
        bool $hasPayment = true,
        array $shippingOverrides = [],
        bool $virtual = false
    ): array {
        $captured = [];

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(
            function (array $data) use (&$captured, $json): Json {
                $captured = $data;

                return $json;
            }
        );
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturn($json);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        $shipping = $this->shippingAddress($shippingOverrides);

        $quote = $this->createStub(Quote::class);
        $quote->method('getItemsCount')->willReturn($items);
        $quote->method('getId')->willReturn($quoteId);
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->method('isVirtual')->willReturn($virtual);
        // A virtual quote's billing address is the one BillingInformation saved.
        $quote->method('getBillingAddress')->willReturn($this->shippingAddress(['firstname' => 'Grace', 'email' => 'grace@example.test']));

        $session = $this->createStub(CheckoutSession::class);
        $session->method('getQuote')->willReturn($quote);

        $management = $this->createStub(PaymentInformationManagementInterface::class);
        $management->method('savePaymentInformationAndPlaceOrder')->willReturnCallback(
            function (int $cartId, PaymentInterface $payment, ?AddressInterface $billing = null) use ($failure, $orderId): int {
                if ($failure !== null) {
                    throw $failure;
                }
                $this->placed[] = [$cartId, $payment, $billing];

                return $orderId;
            }
        );

        $captcha = $this->createStub(ReCaptchaValidator::class);
        $captcha->method('isValid')->willReturnCallback(
            static function () use ($captchaValid, $onCaptcha): bool {
                if ($onCaptcha !== null) {
                    $onCaptcha();
                }

                return $captchaValid;
            }
        );

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route): string => 'https://shop.test/' . $route
        );

        $orderRepository = $this->createStub(OrderRepositoryInterface::class);
        $orderRepository->method('get')->willReturnCallback(
            function () use ($orderFailure, $hasPayment, $gatewayUrl, $params): OrderInterface {
                if ($orderFailure !== null) {
                    throw $orderFailure;
                }

                $method = $this->createStub(MethodInterface::class);
                $method->method('getConfigData')->willReturnCallback(
                    static fn (string $field): string => $field === 'order_place_redirect_url' ? $gatewayUrl : ''
                );

                // The concrete order payment, not the interface: `getMethodInstance()` — which is
                // how the gateway's own configured redirect is read — is declared on the model and
                // not on `OrderPaymentInterface`, so a double of the interface cannot answer it.
                $payment = $this->createStub(OrderPayment::class);
                $payment->method('getMethodInstance')->willReturn($method);
                $payment->method('getMethod')->willReturn((string) ($params['method'] ?? ''));

                $order = $this->createStub(OrderInterface::class);
                $order->method('getPayment')->willReturn($hasPayment ? $payment : null);

                return $order;
            }
        );

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $path === self::REDIRECT_MAP_PATH ? $adminMap : null
        );

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->logged[] = (string) $message;
            }
        );

        // Core's validator in miniature: the signed-in customer owns addresses 1, 3 and 4, 2 is someone else's.
        $validator = $this->createStub(QuoteAddressValidator::class);
        $validator->method('validateForCart')->willReturnCallback(
            static function (mixed $cart, AddressInterface $address): void {
                $id = $address->getCustomerAddressId();
                if ($id && !in_array($id, [1, 2, 3, 4], true)) {
                    throw new NoSuchEntityException(new Phrase('No such entity with %1 = %2', ['addressId', $id]));
                }
                if ($id && !in_array($id, [1, 3, 4], true)) {
                    throw new NoSuchEntityException(new Phrase('Invalid customer address id %1', [$id]));
                }
            }
        );

        $controller = new \Nebula\Checkout\Controller\Checkout\PaymentInformation(
            $request,
            $resultFactory,
            $session,
            $management,
            $this->paymentFactory(),
            $this->addressFactory(),
            new SavedAddressValidator($validator),
            $url,
            $orderRepository,
            $scopeConfig,
            $captcha,
            $logger,
            $resolvers,
            $redirectMap
        );
        $controller->execute();

        return $captured;
    }

    /**
     * The shipping address on the quote, as the copy path reads it.
     *
     * @param array<string, mixed> $overrides
     */
    private function shippingAddress(array $overrides): QuoteAddress
    {
        $values = $overrides + [
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'email' => 'ada@example.test',
            'street' => ['12 Marylebone Rd', 'Floor 2'],
            'city' => 'London',
            'postcode' => 'NW1 5LS',
            'country_id' => 'GB',
            'telephone' => '020 7946 0958',
            'company' => 'Analytical Engines Ltd',
            'region_id' => 43,
            'region' => 'Greater London',
        ];

        $address = $this->createStub(QuoteAddress::class);
        foreach (
            [
            'getFirstname' => 'firstname',
            'getLastname' => 'lastname',
            'getEmail' => 'email',
            'getStreet' => 'street',
            'getCity' => 'city',
            'getPostcode' => 'postcode',
            'getCountryId' => 'country_id',
            'getTelephone' => 'telephone',
            'getCompany' => 'company',
            'getRegionId' => 'region_id',
            'getRegion' => 'region',
            ] as $method => $key
        ) {
            $address->method($method)->willReturn($values[$key]);
        }

        return $address;
    }

    /**
     * Payment and address doubles that REMEMBER what was set on them.
     *
     * The controller's whole job in `buildPayment()` and `buildBillingAddress()` is what it puts on
     * these objects, so a plain stub — which answers its getters from whatever the test configured,
     * regardless of what the code under test did — would assert nothing at all. Magento's concrete
     * models are AbstractModels with a constructor full of infrastructure, so the doubles carry
     * their own state instead.
     */
    private function paymentFactory(): PaymentInterfaceFactory
    {
        $factory = $this->createStub(PaymentInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn (): PaymentInterface => $this->statefulPayment());

        return $factory;
    }

    private function statefulPayment(): PaymentInterface
    {
        $state = new \ArrayObject(['method' => null, 'additional' => null, 'po' => null, 'ext' => null]);

        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('setMethod')->willReturnCallback(
            static function (mixed $value) use ($state, $payment): PaymentInterface {
                $state['method'] = $value;

                return $payment;
            }
        );
        $payment->method('getMethod')->willReturnCallback(static fn (): mixed => $state['method']);
        $payment->method('setAdditionalData')->willReturnCallback(
            static function (mixed $value) use ($state, $payment): PaymentInterface {
                $state['additional'] = $value;

                return $payment;
            }
        );
        $payment->method('getAdditionalData')->willReturnCallback(static fn (): mixed => $state['additional']);
        $payment->method('setPoNumber')->willReturnCallback(
            static function (mixed $value) use ($state, $payment): PaymentInterface {
                $state['po'] = $value;

                return $payment;
            }
        );
        $payment->method('getPoNumber')->willReturnCallback(static fn (): mixed => $state['po']);

        // Present from the start, the way a real payment's extension attributes are — the controller
        // reads them, writes the agreement ids on, and sets them back.
        $extension = new class implements \Magento\Quote\Api\Data\PaymentExtensionInterface {
            /** @var list<int>|null */
            private ?array $agreementIds = null;

            public function getAgreementIds()
            {
                return $this->agreementIds;
            }

            public function setAgreementIds($agreementIds)
            {
                $this->agreementIds = $agreementIds;

                return $this;
            }
        };

        $payment->method('getExtensionAttributes')->willReturnCallback(
            static fn (): mixed => $extension
        );
        $payment->method('setExtensionAttributes')->willReturnCallback(
            function (mixed $value) use ($payment): PaymentInterface {
                $this->extensionsSetBack[] = $value;

                return $payment;
            }
        );

        return $payment;
    }

    private function addressFactory(): AddressInterfaceFactory
    {
        $factory = $this->createStub(AddressInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn (): AddressInterface => $this->statefulAddress());

        return $factory;
    }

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
     * @param list<string> $asked
     */
    private function resolver(?string $answer, string $name = 'r', array &$asked = []): CheckoutRedirectResolverInterface
    {
        return new class ($answer, $name, $asked) implements CheckoutRedirectResolverInterface {
            /** @param list<string> $asked */
            public function __construct(private ?string $answer, private string $name, private array &$asked)
            {
            }

            public function resolve(OrderInterface $order): ?string
            {
                $this->asked[] = $this->name;

                return $this->answer;
            }
        };
    }

    private function resolverThatThrows(\Throwable $failure): CheckoutRedirectResolverInterface
    {
        return new class ($failure) implements CheckoutRedirectResolverInterface {
            public function __construct(private \Throwable $failure)
            {
            }

            public function resolve(OrderInterface $order): ?string
            {
                throw $this->failure;
            }
        };
    }
}
