<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Validation\ValidationResult;
use Magento\ReCaptchaUi\Model\CaptchaResponseResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Checkout\Model\Checkout\ReCaptchaValidator;

/**
 * The only thing standing between a bot and this checkout's place-order endpoint.
 *
 * Magento validates checkout reCAPTCHA at the webapi layer, on the `X-ReCaptcha` header of the REST
 * payment-information call. This checkout does not go through the webapi — it is a same-origin
 * controller — so that validation never runs, and a store with reCAPTCHA switched on for
 * `place_order` would have been protected on the Luma checkout and open on this one. This class is
 * the re-run, and it is the whole protection.
 *
 * Which makes the shape of its answer the point. It returns "may this order proceed", and there are
 * two ways to get that wrong. Fail open when reCAPTCHA is on, and the feature the merchant switched
 * on does nothing. Fail closed when it is off — or absent — and every order on every store without
 * reCAPTCHA stops. So the boundary is exact: **anything before "reCAPTCHA is confirmed enabled"
 * answers yes; everything after it answers no unless a token verifies.**
 *
 * The reCAPTCHA services are pulled from the ObjectManager rather than injected, because this module
 * must load on an install that does not have them — a constructor type-hint on a class that is not
 * there breaks DI compilation for everyone. The cost is that nothing type-checks those calls, which
 * is the other reason this file exists.
 */
class ReCaptchaValidatorTest extends TestCase
{
    /** @var list<string> */
    private array $resolved = [];

    // ── before reCAPTCHA is known to be on: yes ─────────────────────────────────────────────────

    /**
     * The common case, and the one that must never fail closed: most stores do not have the
     * reCAPTCHA modules installed at all.
     */
    public function testAnInstallWithoutTheReCaptchaModulesLetsTheOrderThrough(): void
    {
        $this->assertTrue($this->validator(hasModule: false)->isValid());
        $this->assertSame([], $this->resolved, 'And nothing is asked of the object manager.');
    }

    public function testReCaptchaInstalledButSwitchedOffLetsTheOrderThrough(): void
    {
        $this->assertTrue($this->validator(enabled: false)->isValid());
    }

    /**
     * The modules are registered but their services will not resolve — a half-finished install, a
     * broken di.xml. Treated as "not enabled", because a store that cannot answer whether reCAPTCHA
     * is on has not switched it on, and refusing every order would be a checkout outage.
     */
    #[DataProvider('brokenInfrastructureProvider')]
    public function testInfrastructureThatWillNotResolveIsTreatedAsSwitchedOff(\Throwable $failure): void
    {
        $this->assertTrue($this->validator(enabled: $failure)->isValid());
    }

    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function brokenInfrastructureProvider(): array
    {
        return [
            'the service is not wired' => [new \RuntimeException('Class does not exist')],
            'a changed signature' => [new \TypeError('isCaptchaEnabledFor(): Argument #1')],
            'an error rather than an exception' => [new \Error('Call to a member function on null')],
        ];
    }

    // ── after reCAPTCHA is known to be on: no, unless a token verifies ──────────────────────────

    public function testAVerifiedTokenLetsTheOrderThrough(): void
    {
        $this->assertTrue($this->validator(valid: true)->isValid());
    }

    public function testAnUnverifiedTokenStopsTheOrder(): void
    {
        $this->assertFalse($this->validator(valid: false)->isValid());
    }

    /**
     * No token in the request at all — a form posted without the widget, which is exactly what an
     * automated request looks like. Core signals this as an `InputException` from the resolver, and
     * it is caught separately from everything else because it is the expected shape of an attack
     * rather than a fault.
     */
    public function testAMissingTokenStopsTheOrder(): void
    {
        $this->assertFalse($this->validator(token: new InputException(new Phrase('Can not resolve reCAPTCHA parameter.')))->isValid());
    }

    /**
     * Everything else, once reCAPTCHA is confirmed on, is also a refusal. This is the fail-closed
     * half, and it is the half that is easy to get backwards: a store that turned reCAPTCHA on and
     * whose verification then breaks must stop taking orders, not start taking them unchecked.
     *
     * @param 'config'|'token'|'validate' $stage
     */
    #[DataProvider('failureStageProvider')]
    public function testAnythingThatBreaksAfterReCaptchaIsOnStopsTheOrder(string $stage, \Throwable $failure): void
    {
        $this->assertFalse($this->validator(...[$stage => $failure])->isValid());
    }

    /**
     * @return array<string, array{0: string, 1: \Throwable}>
     */
    public static function failureStageProvider(): array
    {
        return [
            'the validation config will not load' => ['config', new \RuntimeException('No config for place_order')],
            'the token resolver throws something unexpected' => ['token', new \RuntimeException('bad request')],
            'the verifier cannot reach Google' => ['validate', new \RuntimeException('cURL error 28: timeout')],
            'the verifier has a changed signature' => ['validate', new \TypeError('isValid(): Argument #2')],
        ];
    }

    // ── the wiring itself ──────────────────────────────────────────────────────────────────────

    /**
     * One form id, used for the enabled check, the config lookup and nothing else. `place_order` is
     * what Magento's own checkout reCAPTCHA registers, so a different string here would read the
     * merchant's setting for a form that does not exist — which is off, always, silently.
     */
    public function testItAsksAboutTheFormMagentoCallsPlaceOrder(): void
    {
        $this->assertSame('place_order', ReCaptchaValidator::FORM_ID);
    }

    /**
     * Nothing is resolved until it is needed. The enabled check comes first and the verification
     * services only after it says yes — so a store with reCAPTCHA off pays for one lookup, not
     * four, on every order it takes.
     */
    public function testNothingIsResolvedBeyondTheEnabledCheckWhenReCaptchaIsOff(): void
    {
        $this->validator(enabled: false)->isValid();

        $this->assertSame([IsCaptchaEnabledInterface::class], $this->resolved);
    }

    public function testTheVerificationServicesAreResolvedOnlyOnceReCaptchaIsOn(): void
    {
        $this->validator(valid: true)->isValid();

        $this->assertSame(
            [
                IsCaptchaEnabledInterface::class,
                ValidationConfigResolverInterface::class,
                CaptchaResponseResolverInterface::class,
                ValidatorInterface::class,
            ],
            $this->resolved
        );
    }

    /** The token is read from the request this controller was given, not from a fresh one. */
    public function testTheTokenIsResolvedFromTheRequestBeingHandled(): void
    {
        $seen = [];
        $request = $this->createStub(RequestInterface::class);

        $this->validator(valid: true, request: $request, onResolveToken: static function ($given) use (&$seen): void {
            $seen[] = $given;
        })->isValid();

        $this->assertSame([$request], $seen);
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    private function validator(
        bool $hasModule = true,
        bool|\Throwable $enabled = true,
        \Throwable|null $config = null,
        \Throwable|null $token = null,
        bool|\Throwable $valid = true,
        \Throwable|null $validate = null,
        ?RequestInterface $request = null,
        ?callable $onResolveToken = null
    ): ReCaptchaValidator {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => $hasModule && $name === 'Magento_ReCaptchaUi'
        );

        $isEnabled = $this->createStub(IsCaptchaEnabledInterface::class);
        $isEnabled->method('isCaptchaEnabledFor')->willReturnCallback(
            static function () use ($enabled): bool {
                if ($enabled instanceof \Throwable) {
                    throw $enabled;
                }

                return $enabled;
            }
        );

        $configResolver = $this->createStub(ValidationConfigResolverInterface::class);
        $configResolver->method('get')->willReturnCallback(
            function () use ($config): ValidationConfigInterface {
                if ($config !== null) {
                    throw $config;
                }

                return $this->createStub(ValidationConfigInterface::class);
            }
        );

        $tokenResolver = $this->createStub(CaptchaResponseResolverInterface::class);
        $tokenResolver->method('resolve')->willReturnCallback(
            static function (RequestInterface $given) use ($token, $onResolveToken): string {
                if ($onResolveToken !== null) {
                    $onResolveToken($given);
                }
                if ($token !== null) {
                    throw $token;
                }

                return 'a-token-from-the-widget';
            }
        );

        // The real result object, not a double: it is a value type whose `isValid()` is derived
        // from the error list it was constructed with, and doubling it would assert the derivation
        // this test does not own.
        $result = new ValidationResult($valid === true ? [] : ['The reCAPTCHA was not verified.']);

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('isValid')->willReturnCallback(
            static function () use ($validate, $result): ValidationResult {
                if ($validate !== null) {
                    throw $validate;
                }

                return $result;
            }
        );

        $services = [
            IsCaptchaEnabledInterface::class => $isEnabled,
            ValidationConfigResolverInterface::class => $configResolver,
            CaptchaResponseResolverInterface::class => $tokenResolver,
            ValidatorInterface::class => $validator,
        ];

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            function (string $type) use ($services): object {
                $this->resolved[] = $type;

                return $services[$type];
            }
        );

        return new ReCaptchaValidator($moduleList, $objectManager, $request ?? $this->createStub(RequestInterface::class));
    }
}
