<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Model\Template\FilterProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Cms\Model\Template\Filter as CmsBlockFilter;
use Magento\Framework\Escaper;
use Magento\Framework\Phrase;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Checkout\Block\Success;
use Nebula\Checkout\Block\Success\Timeline;
use Nebula\Checkout\Model\Config;
use Nebula\Checkout\Model\Timeline\StepPool;
use Nebula\Checkout\ViewModel\OrderItemOptions;

/**
 * The success page: the order-status timeline, and the merchant content around it.
 *
 * The timeline is a small state machine with one non-obvious rule. A step is not marked done because
 * *it* was reached — it is marked done because a **later** step was. An order that is `complete` but
 * whose `processing` state has long passed still has to show Processing as finished, and the only
 * thing making that true is that the furthest reached index wins and everything before it follows.
 * Resolve each step independently and a delivered order shows Processing as upcoming, which reads as
 * an order that skipped a step.
 *
 * Exactly one step is `current`, and it is the furthest reached one rather than the next unreached
 * one. That distinction is what makes a completed order show Delivered as where it is, rather than
 * pointing past the end of the timeline at nothing.
 */
class SuccessPageTest extends TestCase
{
    /** The shipped shape, near enough: one always-on step, two reachable, one extension seam. */
    private const STEPS = [
        'placed' => ['label' => 'Order placed', 'always' => true, 'sort_order' => 10],
        'processing' => ['label' => 'Processing', 'states' => ['processing', 'complete'], 'sort_order' => 20],
        'shipped' => ['label' => 'Shipped', 'has_shipment' => true, 'states' => ['complete'], 'sort_order' => 30],
        'delivered' => ['label' => 'Delivered', 'sort_order' => 40],
    ];

    // ── the timeline ───────────────────────────────────────────────────────────────────────────

    /** A fresh order: only the always-on step is reached, and it is where the shopper is. */
    public function testANewOrderIsAtTheFirstStep(): void
    {
        $steps = $this->timeline(state: 'new')->getSteps();

        $this->assertSame(
            ['placed' => 'current', 'processing' => 'upcoming', 'shipped' => 'upcoming', 'delivered' => 'upcoming'],
            $this->states($steps)
        );
    }

    public function testAnOrderBeingProcessedHasMovedOn(): void
    {
        $steps = $this->timeline(state: 'processing')->getSteps();

        $this->assertSame(
            ['placed' => 'done', 'processing' => 'current', 'shipped' => 'upcoming', 'delivered' => 'upcoming'],
            $this->states($steps)
        );
    }

    /**
     * The rule that is easy to get wrong. `shipped` is reached because a shipment exists; `placed`
     * and `processing` are marked done because something LATER was reached, not because each was
     * individually checked. Resolve them independently and an order whose state moved past
     * `processing` shows that step as upcoming — a timeline that appears to have skipped a stage.
     */
    public function testEverythingBeforeTheFurthestReachedStepIsDone(): void
    {
        $steps = $this->timeline(state: 'complete', shipments: 1)->getSteps();

        $this->assertSame(
            ['placed' => 'done', 'processing' => 'done', 'shipped' => 'current', 'delivered' => 'upcoming'],
            $this->states($steps)
        );
    }

    /**
     * And it holds when the intervening step is not reached at all. An order shipped straight from
     * a state the middle step does not list still shows a continuous timeline rather than a gap.
     */
    public function testAStepNobodyReachedIsStillDoneOnceALaterOneIs(): void
    {
        $steps = $this->timeline(state: 'holded', shipments: 1)->getSteps();

        $this->assertSame(
            ['placed' => 'done', 'processing' => 'done', 'shipped' => 'current', 'delivered' => 'upcoming'],
            $this->states($steps)
        );
    }

    /** Exactly one, always — a timeline with two "you are here" markers points at neither. */
    #[DataProvider('orderStateProvider')]
    public function testThereIsExactlyOneCurrentStep(string $state, int $shipments): void
    {
        $steps = $this->timeline(state: $state, shipments: $shipments)->getSteps();

        $this->assertCount(1, array_filter($steps, static fn (array $s): bool => $s['state'] === 'current'));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function orderStateProvider(): array
    {
        return [
            'new' => ['new', 0],
            'processing' => ['processing', 0],
            'complete with a shipment' => ['complete', 1],
            'a state nothing lists' => ['payment_review', 0],
        ];
    }

    /** A status match reaches a step too, which is how a carrier extension hooks its own in. */
    public function testAStatusReachesAStepJustAsAStateDoes(): void
    {
        $pool = new StepPool([
            'placed' => ['label' => 'Order placed', 'always' => true, 'sort_order' => 10],
            'delivered' => ['label' => 'Delivered', 'statuses' => ['postnl_delivered'], 'sort_order' => 20],
        ]);

        $steps = $this->timeline(state: 'complete', status: 'postnl_delivered', pool: $pool)->getSteps();

        $this->assertSame(['placed' => 'done', 'delivered' => 'current'], $this->states($steps));
    }

    /** A shipment-gated step is not reached while the order has none. */
    public function testAShipmentGatedStepWaitsForAShipment(): void
    {
        $steps = $this->timeline(state: 'processing', shipments: 0)->getSteps();

        $this->assertSame('upcoming', $this->states($steps)['shipped']);
    }

    /**
     * A timeline where nothing has been reached has no "you are here" marker at all, rather than
     * pointing at its first step by default. It cannot happen with the shipped pool — `placed` is
     * always reached — but an extension that replaces the first step can produce it, and defaulting
     * to the first step would tell a shopper their order had reached a stage it has not.
     */
    public function testATimelineNothingHasReachedHasNoCurrentStep(): void
    {
        $pool = new StepPool([
            'paid' => ['label' => 'Paid', 'states' => ['processing'], 'sort_order' => 10],
            'shipped' => ['label' => 'Shipped', 'has_shipment' => true, 'sort_order' => 20],
        ]);

        $steps = $this->timeline(state: 'pending_payment', pool: $pool)->getSteps();

        $this->assertSame(['paid' => 'upcoming', 'shipped' => 'upcoming'], $this->states($steps));
    }

    /** The label falls back to the code, so a step added without one is still readable. */
    public function testAStepWithNoLabelIsShownAsItsCode(): void
    {
        $pool = new StepPool(['mystery' => ['always' => true, 'sort_order' => 10]]);

        $this->assertSame('mystery', $this->timeline(pool: $pool)->getSteps()[0]['label']);
    }

    /**
     * A success page reached without an order — a refresh, a bookmark, a session that expired — has
     * no timeline rather than an empty scaffold or a fatal.
     */
    public function testAPageWithNoOrderHasNoTimelineAndNoTracks(): void
    {
        $timeline = $this->timeline(orderId: 0);

        $this->assertNull($timeline->getOrder());
        $this->assertSame([], $timeline->getSteps());
        $this->assertSame([], $timeline->getTracks());
    }

    public function testShipmentTracksAreListedWithTheirCarrierAndNumber(): void
    {
        $timeline = $this->timeline(tracks: [
            ['title' => 'PostNL', 'number' => '3STBJG123456789'],
            ['title' => 'DHL', 'number' => 'JVGL0000001'],
        ]);

        $this->assertSame([
            ['title' => 'PostNL', 'number' => '3STBJG123456789'],
            ['title' => 'DHL', 'number' => 'JVGL0000001'],
        ], $timeline->getTracks());
    }

    /** An order with no shipments has no tracks, which is an empty list rather than an absence. */
    public function testAnOrderWithNoShipmentsHasNoTracks(): void
    {
        $this->assertSame([], $this->timeline(tracks: [])->getTracks());
    }

    // ── the order lines ────────────────────────────────────────────────────────────────────────

    /**
     * Each line lists what was chosen, and a typed value that looks like markup is printed as
     * escaped text. The view model hands back the literal text; this pins that the template
     * escapes it rather than trusting it.
     */
    public function testALineListsItsOptionsAndPrintsATypedValueAsText(): void
    {
        $html = $this->renderSuccess([
            ['label' => 'Size', 'value' => 'XS'],
            ['label' => 'Engraving', 'value' => '<img src=x onerror=alert(1)>'],
        ]);

        $this->assertStringContainsString('<dt>Size:</dt> <dd>XS</dd>', $html);
        $this->assertStringContainsString('<dd>&lt;img src=x onerror=alert(1)&gt;</dd>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function testALineWithoutOptionsPrintsNoOptionList(): void
    {
        $this->assertStringNotContainsString('c-summary-options', $this->renderSuccess([]));
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, string> $steps
     * @return array<string, string> code => state, which is how the template reads it
     */
    private function states(array $steps): array
    {
        return array_column($steps, 'state', 'code');
    }

    /**
     * @param list<array{title: string, number: string}> $tracks
     */
    private function timeline(
        string $state = 'new',
        string $status = 'pending',
        int $shipments = 0,
        int $orderId = 100000001,
        ?StepPool $pool = null,
        array $tracks = []
    ): Timeline {
        $shipmentCollection = $this->createStub(\Magento\Framework\Data\Collection::class);
        $shipmentCollection->method('getSize')->willReturn($shipments);

        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn($orderId ?: null);
        $order->method('getState')->willReturn($state);
        $order->method('getStatus')->willReturn($status);
        $order->method('getShipmentsCollection')->willReturn($shipmentCollection);
        $order->method('getTracksCollection')->willReturn(new \ArrayIterator(array_map(
            function (array $row): object {
                $track = $this->createStub(\Magento\Sales\Model\Order\Shipment\Track::class);
                $track->method('getTitle')->willReturn($row['title']);
                $track->method('getTrackNumber')->willReturn($row['number']);

                return $track;
            },
            $tracks
        )));

        $session = $this->createStub(CheckoutSession::class);
        $session->method('getLastRealOrder')->willReturn($order);

        return new Timeline($this->blockContext(), $session, $pool ?? new StepPool(self::STEPS));
    }

    /**
     * A block context stub. `AbstractBlock` reads a dozen services out of it and keeps them; none is
     * touched by the methods under test, so the generated doubles are enough and building a real one
     * would mean standing up half the view layer.
     */
    private function blockContext(): Context
    {
        return $this->createStub(Context::class);
    }

    /**
     * Render the native success template for an order with one line.
     *
     * @param list<array{label: string, value: string}> $lines what the line's options resolve to
     * @return string the rendered HTML
     */
    private function renderSuccess(array $lines): string
    {
        $item = $this->createStub(OrderItem::class);
        $item->method('getName')->willReturn('Tee');
        $item->method('getQtyOrdered')->willReturn(1.0);
        $order = $this->createStub(Order::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getRealOrderId')->willReturn('000000042');
        $order->method('formatPrice')->willReturn('$1.00');

        $options = $this->createStub(OrderItemOptions::class);
        $options->method('lines')->willReturn($lines);

        $block = $this->createStub(Success::class);
        $block->method('getOrder')->willReturn($order);
        $block->method('getContinueUrl')->willReturn('https://shop.test/');
        $block->method('getData')->willReturnMap([['item_options', null, $options]]);
        $block->method('getLayout')->willReturn($this->createStub(LayoutInterface::class));
        // escapeUrl() asks the object manager for the inline translator unless one is set.
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))
            ->setValue($escaper, $this->createStub(InlineInterface::class));

        ob_start();
        try {
            (static function (Success $block, Escaper $escaper): void {
                include __DIR__ . '/../../view/frontend/templates/success/native.phtml';
            })($block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
