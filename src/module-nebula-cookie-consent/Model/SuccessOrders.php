<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The order (or orders, for multishipping) of the success page being rendered, shaped the way
 * Magento_GoogleGtag shapes them for its `purchase` event. Magento_GoogleGtag keeps this on a
 * layout block, which the NFT layout strip removes, so the ids are captured from the same success
 * events (Observer\CaptureSuccessOrders) and read back by ViewModel\Tags.
 */
class SuccessOrders
{
    /** @var int[] */
    private array $orderIds = [];

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param mixed $orderIds
     */
    public function setOrderIds($orderIds): void
    {
        $this->orderIds = is_array($orderIds) ? array_values(array_filter(array_map('intval', $orderIds))) : [];
    }

    /**
     * @return ?array{orders: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>}
     */
    public function getTrackingData(): ?array
    {
        if ($this->orderIds === []) {
            return null;
        }
        $criteria = $this->searchCriteriaBuilder->addFilter('entity_id', $this->orderIds, 'in')->create();
        $store = $this->storeManager->getStore();
        $affiliation = $store instanceof Store ? (string) $store->getFrontendName() : (string) $store->getName();
        $orders = [];
        $products = [];
        foreach ($this->orderRepository->getList($criteria)->getItems() as $order) {
            if (!$order instanceof Order) {
                continue;
            }
            foreach ($order->getAllVisibleItems() as $item) {
                $products[] = [
                    'item_id' => (string) $item->getSku(),
                    'item_name' => (string) $item->getName(),
                    'affiliation' => $affiliation,
                    'price' => round((float) $item->getPrice(), 2),
                    'quantity' => (int) $item->getQtyOrdered(),
                ];
            }
            $orders[] = [
                'transaction_id' => (string) $order->getIncrementId(),
                'value' => round((float) $order->getGrandTotal(), 2),
                'tax' => round((float) $order->getTaxAmount(), 2),
                'shipping' => round((float) $order->getShippingAmount(), 2),
                'currency' => (string) $order->getOrderCurrencyCode(),
            ];
        }

        return $orders === [] ? null : ['orders' => $orders, 'products' => $products];
    }
}
