<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Timeline;

/**
 * Registry of order-status timeline steps, populated via di.xml.
 *
 * This is the extension seam for the success-page timeline: shipping/tracking
 * extensions (PostNL, Sendcloud, …) merge into this type's `steps` argument to
 *   - map their custom order statuses to a step (so the timeline advances on their
 *     status changes), e.g. add `postnl_delivered` to the `delivered` step, or
 *   - add a new step entirely.
 * Per-step tracking UI is injected separately via the layout containers
 * `checkout.success.timeline.<code>` (see checkout_onepage_success.xml).
 *
 * Each step entry:
 *   label        — shown next to the marker
 *   states       — Magento order STATES that mark this step reached
 *   statuses     — Magento order STATUSES that mark this step reached
 *   has_shipment — when true, the step is reached once the order has any shipment
 *   physical     — when true, the step is left out for an order with nothing to ship
 *   always       — when true, the step is always reached (e.g. "Order placed")
 *   sort_order   — timeline order (ascending)
 */
class StepPool
{
    /**
     * @param array<string,array{label?:string,states?:string[],statuses?:string[],has_shipment?:bool,physical?:bool,always?:bool,sort_order?:int}> $steps
     */
    public function __construct(
        private readonly array $steps = []
    ) {
    }

    /**
     * Steps ordered by sort_order.
     *
     * @return array<string,array{label?:string,states?:string[],statuses?:string[],has_shipment?:bool,physical?:bool,always?:bool,sort_order?:int}>
     */
    public function getSteps(): array
    {
        $steps = array_filter($this->steps, static fn ($step): bool => is_array($step));
        uasort(
            $steps,
            static fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0))
        );

        return $steps;
    }
}
