<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Shipment;
use Nebula\Reviews\Model\Request\Config;
use Nebula\Reviews\Model\Request\DueDate;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;

/**
 * Queues the review request when an order ships. Only the first shipment sets the due date; the
 * queue ignores later ones.
 */
class QueueReviewRequest implements ObserverInterface
{
    /**
     * @param Config $config
     * @param DueDate $dueDate
     * @param RequestQueue $queue
     */
    public function __construct(
        private readonly Config $config,
        private readonly DueDate $dueDate,
        private readonly RequestQueue $queue
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var Shipment|null $shipment */
        $shipment = $observer->getEvent()->getData('shipment');
        if ($shipment === null || !$shipment->getOrderId()) {
            return;
        }
        $storeId = (int) $shipment->getStoreId();
        if (!$this->config->isEnabled($storeId)) {
            return;
        }
        $shippedAt = (string) ($shipment->getCreatedAt() ?: gmdate('Y-m-d H:i:s'));
        $this->queue->enqueue(
            (int) $shipment->getOrderId(),
            $storeId,
            $this->dueDate->compute($shippedAt, $this->config->delayDays($storeId))
        );
    }
}
