<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Checkout;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\ReCaptchaUi\Model\CaptchaResponseResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;

/**
 * Server-side reCAPTCHA validation for the native place-order (Magento_ReCaptchaCheckout).
 *
 * Magento's checkout reCAPTCHA validates at the webapi layer (the X-ReCaptcha
 * header on the REST payment-information call), which this native checkout — a
 * same-origin controller, not the webapi — bypasses. So we re-run the same
 * validation here, for the `place_order` form id, using the exact core services
 * (the pattern used by ReCaptchaUser's LoginObserver): resolve the token from
 * the request (g-recaptcha-response), fetch the validation config, verify.
 *
 * The reCAPTCHA services are resolved lazily via the ObjectManager guarded by
 * ModuleListInterface, so this module keeps NO hard dependency on the reCAPTCHA
 * modules and self-suppresses when they are absent or reCAPTCHA is disabled.
 * Fails CLOSED once reCAPTCHA is confirmed enabled: an enabled-but-unverifiable
 * request is rejected, never let through.
 */
class ReCaptchaValidator
{
    public const FORM_ID = 'place_order';

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @return bool true when the order may proceed (reCAPTCHA off/absent, or a
     *              valid token); false only when reCAPTCHA is on and the token is
     *              missing or invalid.
     */
    public function isValid(): bool
    {
        if (!$this->moduleList->has('Magento_ReCaptchaUi')) {
            return true;
        }

        try {
            $enabled = $this->objectManager->get(IsCaptchaEnabledInterface::class)
                ->isCaptchaEnabledFor(self::FORM_ID);
        } catch (\Throwable) {
            // reCAPTCHA infra not resolvable → treat as not enabled.
            return true;
        }

        if (!$enabled) {
            return true;
        }

        // reCAPTCHA IS enabled from here → fail closed on any problem.
        try {
            $config = $this->objectManager->get(ValidationConfigResolverInterface::class)->get(self::FORM_ID);
            try {
                $token = $this->objectManager->get(CaptchaResponseResolverInterface::class)->resolve($this->request);
            } catch (InputException) {
                return false;
            }
            return $this->objectManager->get(ValidatorInterface::class)->isValid($token, $config)->isValid();
        } catch (\Throwable) {
            return false;
        }
    }
}
