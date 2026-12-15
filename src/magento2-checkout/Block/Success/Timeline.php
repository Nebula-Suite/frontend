<?php

declare(strict_types=1);

namespace Nebula\Checkout\Block\Success;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use Nebula\Checkout\Model\Timeline\StepPool;

/**
 * Order-status timeline for the success page — a generic, extensible progress
 * indicator (Order placed → Processing → Shipped → Delivered) driven by the
 * Magento order state/status.
 *
 * Extension points (this block only "opens up" the timeline; it ships no carrier
 * integration itself):
 *  - Steps + status mapping: merge into {@see StepPool} via di.xml.
 *  - Per-step tracking UI: add blocks to the layout container
 *    `checkout.success.timeline.<code>` (rendered by getStepContentHtml()).
 * Native Magento shipment tracks are shown out of the box.
 */
class Timeline extends Template
{
    /** @param array<string, mixed> $data */
    public function __construct(
        Context $context,
        private readonly CheckoutSession $checkoutSession,
        private readonly StepPool $stepPool,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getOrder(): ?Order
    {
        /** @var Order $order */
        $order = $this->checkoutSession->getLastRealOrder();

        return $order->getId() ? $order : null;
    }

    /**
     * The ordered steps with their resolved state: 'done' (a later step is
     * reached), 'current' (the furthest reached step), or 'upcoming'.
     *
     * @return array<int,array{code:string,label:string,state:string}>
     */
    public function getSteps(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $configs = $this->stepPool->getSteps();
        if ($order->getIsVirtual()) {
            $configs = array_filter($configs, static fn (array $config): bool => empty($config['physical']));
        }
        $codes = array_keys($configs);

        $reachedIndex = -1;
        foreach (array_values($codes) as $i => $code) {
            if ($this->isReached($order, $configs[$code])) {
                $reachedIndex = $i;
            }
        }

        $steps = [];
        foreach (array_values($codes) as $i => $code) {
            $steps[] = [
                'code' => $code,
                'label' => (string) ($configs[$code]['label'] ?? $code),
                'state' => $i < $reachedIndex ? 'done' : ($i === $reachedIndex ? 'current' : 'upcoming'),
            ];
        }

        return $steps;
    }

    /**
     * Native Magento shipment tracks for the order (carrier title + number).
     * Carrier extensions can add richer/live tracking via the per-step container.
     *
     * @return array<int,array{title:string,number:string}>
     */
    public function getTracks(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $tracks = [];
        foreach ($order->getTracksCollection() as $track) {
            $tracks[] = [
                'title' => (string) $track->getTitle(),
                'number' => (string) $track->getTrackNumber(),
            ];
        }

        return $tracks;
    }

    /** Extension-injected content for a step (layout container by step code). */
    public function getStepContentHtml(string $code): string
    {
        return $this->getChildHtml('step_' . $code);
    }

    /**
     * @param array{states?:string[],statuses?:string[],has_shipment?:bool,physical?:bool,always?:bool} $config
     */
    private function isReached(Order $order, array $config): bool
    {
        if (!empty($config['always'])) {
            return true;
        }
        if (in_array((string) $order->getState(), (array) ($config['states'] ?? []), true)) {
            return true;
        }
        if (in_array((string) $order->getStatus(), (array) ($config['statuses'] ?? []), true)) {
            return true;
        }
        if (!empty($config['has_shipment']) && $order->getId()) {
            $shipments = $order->getShipmentsCollection();
            if ($shipments && $shipments->getSize() > 0) {
                return true;
            }
        }

        return false;
    }
}
