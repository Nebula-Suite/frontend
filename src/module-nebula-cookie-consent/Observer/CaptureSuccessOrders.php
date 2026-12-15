<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\CookieConsent\Model\SuccessOrders;

/**
 * Hands the order ids of an order success page to Model\SuccessOrders, as Magento_GoogleGtag's own
 * observer hands them to its layout block.
 */
class CaptureSuccessOrders implements ObserverInterface
{
    public function __construct(private readonly SuccessOrders $successOrders)
    {
    }

    public function execute(Observer $observer): void
    {
        $this->successOrders->setOrderIds($observer->getEvent()->getData('order_ids'));
    }
}
