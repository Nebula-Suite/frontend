<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * The review request queue: one nebula_review_request row per order.
 */
class RequestQueue
{
    public const PENDING = 'pending';
    public const SENT = 'sent';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    private const TABLE = 'nebula_review_request';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Queues an order once. A second shipment finds the row of the first and changes nothing.
     *
     * @param int $orderId
     * @param int $storeId
     * @param string $dueAt UTC 'Y-m-d H:i:s'
     * @return void
     */
    public function enqueue(int $orderId, int $storeId, string $dueAt): void
    {
        $this->connection()->insertArray(
            $this->table(),
            ['order_id', 'store_id', 'status', 'due_at'],
            [[$orderId, $storeId, self::PENDING, $dueAt]],
            AdapterInterface::INSERT_IGNORE
        );
    }

    /**
     * @param string $now UTC 'Y-m-d H:i:s'
     * @param int $limit
     * @return list<array{request_id: int, order_id: int, store_id: int}>
     */
    public function due(string $now, int $limit): array
    {
        $select = $this->connection()->select()
            ->from($this->table(), ['request_id', 'order_id', 'store_id'])
            ->where('status = ?', self::PENDING)
            ->where('due_at <= ?', $now)
            ->order('due_at ASC')
            ->limit($limit);
        $rows = [];
        foreach ($this->connection()->fetchAll($select) as $row) {
            $rows[] = [
                'request_id' => (int) $row['request_id'],
                'order_id' => (int) $row['order_id'],
                'store_id' => (int) $row['store_id'],
            ];
        }

        return $rows;
    }

    /**
     * @param int $requestId
     * @param string $status one of the status constants
     * @param string|null $reason skip reason or send error
     * @param list<string> $recipients
     * @return void
     */
    public function mark(int $requestId, string $status, ?string $reason = null, array $recipients = []): void
    {
        $data = [
            'status' => $status,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 1024),
            'recipients' => $recipients === [] ? null : mb_substr(implode(', ', $recipients), 0, 1024),
        ];
        if ($status === self::SENT) {
            $data['sent_at'] = gmdate('Y-m-d H:i:s');
        }
        $this->connection()->update($this->table(), $data, ['request_id = ?' => $requestId]);
    }

    /**
     * Puts requests back in the queue, due now, whatever their status. The admin resend action.
     *
     * @param list<int> $requestIds
     * @return int rows changed
     */
    public function resend(array $requestIds): int
    {
        if ($requestIds === []) {
            return 0;
        }

        return $this->connection()->update(
            $this->table(),
            ['status' => self::PENDING, 'reason' => null, 'due_at' => gmdate('Y-m-d H:i:s')],
            ['request_id IN (?)' => $requestIds]
        );
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    /**
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
