<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\ViewModel;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Reviews\Model\Gcr\ConsentGate;
use Nebula\Reviews\Model\Gcr\OptIn;

/**
 * The Google Customer Reviews opt-in on the checkout success page.
 */
class GoogleCustomerReviews implements ArgumentInterface
{
    /** @var array<string, mixed>|null|false false until resolved */
    private array|null|false $optIn = false;

    /**
     * @param CheckoutSession $checkoutSession
     * @param OptIn $optInBuilder
     * @param ConsentGate $consentGate
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OptIn $optInBuilder,
        private readonly ConsentGate $consentGate
    ) {
    }

    /**
     * @return array<string, mixed>|null the opt-in data for the order just placed, or null
     */
    public function getOptIn(): ?array
    {
        if ($this->optIn === false) {
            $order = $this->checkoutSession->getLastRealOrder();
            $this->optIn = $order->getId() ? $this->optInBuilder->forOrder($order) : null;
        }

        return $this->optIn;
    }

    /**
     * @return string JSON for the data island, safe inside a script element
     */
    public function getOptInJson(): string
    {
        return (string) json_encode(
            $this->getOptIn(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /**
     * @return string|null the consent category to wait for, or null to load at once
     */
    public function getConsentCategory(): ?string
    {
        $order = $this->checkoutSession->getLastRealOrder();

        return $this->consentGate->isGated((int) $order->getStoreId()) ? ConsentGate::CATEGORY : null;
    }
}
