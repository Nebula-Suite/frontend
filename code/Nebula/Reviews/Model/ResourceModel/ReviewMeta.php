<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Reads and writes the nebula_review row that sits next to a Magento review. Core tables are never
 * changed; a review without a row is unverified and has no reply.
 */
class ReviewMeta
{
    private const TABLE = 'nebula_review';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function saveVerified(int $reviewId, ?int $orderId): void
    {
        $this->connection()->insertOnDuplicate(
            $this->table(),
            ['review_id' => $reviewId, 'is_verified' => $orderId === null ? 0 : 1, 'order_id' => $orderId],
            ['is_verified', 'order_id']
        );
    }

    public function saveReply(int $reviewId, string $reply): void
    {
        $reply = trim($reply);
        $this->connection()->insertOnDuplicate(
            $this->table(),
            [
                'review_id' => $reviewId,
                'shop_reply' => $reply === '' ? null : $reply,
                'shop_reply_at' => $reply === '' ? null : gmdate('Y-m-d H:i:s'),
            ],
            ['shop_reply', 'shop_reply_at']
        );
    }

    /**
     * @param list<int> $reviewIds
     * @return array<int, array{is_verified: bool, shop_reply: string|null, shop_reply_at: string|null}>
     */
    public function getByReviewIds(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $select = $this->connection()->select()
            ->from($this->table(), ['review_id', 'is_verified', 'shop_reply', 'shop_reply_at'])
            ->where('review_id IN (?)', $reviewIds);
        $rows = [];
        foreach ($this->connection()->fetchAll($select) as $row) {
            $rows[(int) $row['review_id']] = [
                'is_verified' => (bool) $row['is_verified'],
                'shop_reply' => $row['shop_reply'] === null ? null : (string) $row['shop_reply'],
                'shop_reply_at' => $row['shop_reply_at'] === null ? null : (string) $row['shop_reply_at'],
            ];
        }

        return $rows;
    }

    private function connection(): \Magento\Framework\DB\Adapter\AdapterInterface
    {
        return $this->resource->getConnection();
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
