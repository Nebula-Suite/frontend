<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;

/**
 * reCAPTCHA resolution for the native checkout's place-order form.
 *
 * Resolves, for the `place_order` form, whether reCAPTCHA is enabled, its type
 * and its site key, so the template can render the v3 wiring (the JS bundle mints
 * a token on submit; Model\Checkout\ReCaptchaValidator verifies it server-side).
 *
 * Magento's @api reCAPTCHA interfaces are resolved lazily via the ObjectManager,
 * guarded by ModuleListInterface, so this module keeps NO hard dependency on
 * Magento_ReCaptchaUi and self-suppresses when reCAPTCHA is absent — the same
 * approach Hyva\Theme\ViewModel\ReCaptcha uses.
 */
class ReCaptcha implements ArgumentInterface
{
    public const TYPE_V3 = 'recaptcha_v3';
    public const FORM_PLACE_ORDER = 'place_order';

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /** True when reCAPTCHA is enabled (and keyed) for the given form id. */
    public function isEnabled(string $formId): bool
    {
        if (!$this->moduleList->has('Magento_ReCaptchaUi')) {
            return false;
        }

        try {
            return $this->objectManager->get(IsCaptchaEnabledInterface::class)->isCaptchaEnabledFor($formId);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * True only when the form is enabled AND configured for reCAPTCHA v3 — the one
     * type the no-RequireJS shim handles. Templates gate the wiring on this.
     */
    public function isV3(string $formId): bool
    {
        return $this->getType($formId) === self::TYPE_V3;
    }

    /** Configured type for the form: 'recaptcha_v3' | 'invisible' | 'recaptcha' | null. */
    public function getType(string $formId): ?string
    {
        if (!$this->isEnabled($formId)) {
            return null;
        }

        try {
            return $this->objectManager->get(CaptchaTypeResolverInterface::class)->getCaptchaTypeFor($formId);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Public site key resolved for the form (empty when reCAPTCHA is off/unknown). */
    public function getSiteKey(string $formId): string
    {
        if (!$this->isEnabled($formId)) {
            return '';
        }

        try {
            $rendering = $this->objectManager->get(UiConfigResolverInterface::class)->get($formId)['rendering'] ?? [];
            return (string) ($rendering['sitekey'] ?? '');
        } catch (\Throwable) {
            return '';
        }
    }
}
