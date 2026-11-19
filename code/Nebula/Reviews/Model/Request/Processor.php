<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\App\Area;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Nebula\Reviews\Model\ResourceModel\CompanyMembers;
use Nebula\Reviews\Model\ResourceModel\OptOut;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;
use Nebula\Reviews\Model\ResourceModel\ReviewedProducts;
use Psr\Log\LoggerInterface;

/**
 * Works one queued request: applies the skip rules, then mails each recipient once and records
 * the outcome on the queue row.
 */
class Processor
{
    public const SKIP_CONSENT = 'consent';
    public const SKIP_ORDER_MISSING = 'order_missing';
    public const SKIP_REVIEWED = 'reviewed';
    public const SKIP_OPTED_OUT = 'opted_out';
    public const SKIP_NO_PRODUCTS = 'no_products';

    /**
     * @param Config $config
     * @param RequestQueue $queue
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderSkip $orderSkip
     * @param ProductPicker $productPicker
     * @param CompanyMembers $companyMembers
     * @param ReviewedProducts $reviewedProducts
     * @param OptOut $optOut
     * @param Recipients $recipients
     * @param ProductRepositoryInterface $productRepository
     * @param OptOutLink $optOutLink
     * @param TransportBuilder $transportBuilder
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly RequestQueue $queue,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderSkip $orderSkip,
        private readonly ProductPicker $productPicker,
        private readonly CompanyMembers $companyMembers,
        private readonly ReviewedProducts $reviewedProducts,
        private readonly OptOut $optOut,
        private readonly Recipients $recipients,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly OptOutLink $optOutLink,
        private readonly TransportBuilder $transportBuilder,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array{request_id: int, order_id: int, store_id: int} $row
     * @return string the status recorded
     */
    public function process(array $row): string
    {
        $requestId = $row['request_id'];
        $storeId = $row['store_id'];
        if (!$this->config->maySend($storeId)) {
            return $this->skip($requestId, self::SKIP_CONSENT);
        }
        try {
            $order = $this->orderRepository->get($row['order_id']);
        } catch (NoSuchEntityException) {
            return $this->skip($requestId, self::SKIP_ORDER_MISSING);
        }
        $reason = $this->orderSkip->reason($order);
        if ($reason !== null) {
            return $this->skip($requestId, $reason);
        }

        $buyerId = (int) $order->getCustomerId();
        $companyId = $this->companyMembers->companyOf($buyerId);
        $reviewers = $companyId === null
            ? [$buyerId]
            : array_values(array_unique([$buyerId, ...$this->companyMembers->memberIds($companyId)]));
        $productIds = $this->productPicker->pick($order);
        $productIds = array_values(array_diff($productIds, $this->reviewedProducts->find($reviewers, $productIds)));
        if ($productIds === []) {
            return $this->skip($requestId, self::SKIP_REVIEWED);
        }
        $products = $this->products($productIds, $storeId);
        if ($products === []) {
            return $this->skip($requestId, self::SKIP_NO_PRODUCTS);
        }

        $admins = $companyId === null ? [] : $this->companyMembers->admins($companyId);
        $buyerEmail = (string) $order->getCustomerEmail();
        $candidates = array_keys([$buyerEmail => true] + $admins);
        $to = $this->recipients->resolve(
            $buyerEmail,
            $this->buyerName($order),
            $admins,
            $this->optOut->filterOptedOut(array_map('strval', $candidates))
        );
        if ($to === []) {
            return $this->skip($requestId, self::SKIP_OPTED_OUT);
        }

        try {
            foreach ($to as $email => $name) {
                $this->send($order, $storeId, $email, $name, $products);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Reviews: review request failed', ['order_id' => $row['order_id'], 'exception' => $e]);
            $this->queue->mark($requestId, RequestQueue::FAILED, $e->getMessage(), array_keys($to));

            return RequestQueue::FAILED;
        }
        $this->queue->mark($requestId, RequestQueue::SENT, null, array_keys($to));

        return RequestQueue::SENT;
    }

    /**
     * @param list<int> $productIds
     * @param int $storeId
     * @return list<DataObject> name and url per enabled product
     */
    private function products(array $productIds, int $storeId): array
    {
        $products = [];
        foreach ($productIds as $productId) {
            try {
                $product = $this->productRepository->getById($productId, false, $storeId);
            } catch (NoSuchEntityException) {
                continue;
            }
            if ((int) $product->getStatus() !== Status::STATUS_ENABLED || !$product->isVisibleInSiteVisibility()) {
                continue;
            }
            $products[] = new DataObject([
                'name' => (string) $product->getName(),
                'url' => $product->getProductUrl() . '#reviews',
            ]);
        }

        return $products;
    }

    /**
     * @param OrderInterface $order
     * @param int $storeId
     * @param string $email
     * @param string $name
     * @param list<DataObject> $products
     * @return void
     */
    private function send(OrderInterface $order, int $storeId, string $email, string $name, array $products): void
    {
        $this->transportBuilder
            ->setTemplateIdentifier($this->config->template($storeId))
            ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
            ->setTemplateVars([
                'customer_name' => $name,
                'order_increment_id' => (string) $order->getIncrementId(),
                'products' => $products,
                'optout_url' => $this->optOutLink->build($email, $storeId),
            ])
            ->setFromByScope($this->config->identity($storeId), $storeId)
            ->addTo($email, $name)
            ->getTransport()
            ->sendMessage();
    }

    /**
     * @param OrderInterface $order
     * @return string
     */
    private function buyerName(OrderInterface $order): string
    {
        return trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname());
    }

    /**
     * @param int $requestId
     * @param string $reason
     * @return string
     */
    private function skip(int $requestId, string $reason): string
    {
        $this->queue->mark($requestId, RequestQueue::SKIPPED, $reason);

        return RequestQueue::SKIPPED;
    }
}
