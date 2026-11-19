<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Review\Model\Review;

/**
 * Reads and writes the nebula_review row that sits next to a Magento review. Core tables are never
 * changed; a review without a row is unverified, has no reply and no company.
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
     * Stores the author's company as it was at submit; later renames of the company leave it alone.
     *
     * @param int $reviewId
     * @param int $companyId
     * @param string $companyName
     * @return void
     */
    public function saveCompany(int $reviewId, int $companyId, string $companyName): void
    {
        $this->connection()->insertOnDuplicate(
            $this->table(),
            ['review_id' => $reviewId, 'company_id' => $companyId, 'company_name' => $companyName],
            ['company_id', 'company_name']
        );
    }

    /**
     * Whether any product review, in any status, is stored for this company and product.
     *
     * @param int $companyId
     * @param int $productId
     * @return bool
     */
    public function companyReviewed(int $companyId, int $productId): bool
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from(['nr' => $this->table()], ['review_id'])
            ->join(['r' => $this->resource->getTableName('review')], 'r.review_id = nr.review_id', [])
            ->join(['e' => $this->resource->getTableName('review_entity')], 'e.entity_id = r.entity_id', [])
            ->where('e.entity_code = ?', Review::ENTITY_PRODUCT_CODE)
            ->where('nr.company_id = ?', $companyId)
            ->where('r.entity_pk_value = ?', $productId)
            ->limit(1);

        return $connection->fetchOne($select) !== false;
    }

    /**
     * @param list<int> $reviewIds
     * @return array<int, array{
     *     is_verified: bool,
     *     shop_reply: string|null,
     *     shop_reply_at: string|null,
     *     company_name: string|null
     * }>
     */
    public function getByReviewIds(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $select = $this->connection()->select()
            ->from($this->table(), ['review_id', 'is_verified', 'shop_reply', 'shop_reply_at', 'company_name'])
            ->where('review_id IN (?)', $reviewIds);
        $rows = [];
        foreach ($this->connection()->fetchAll($select) as $row) {
            $rows[(int) $row['review_id']] = [
                'is_verified' => (bool) $row['is_verified'],
                'shop_reply' => $row['shop_reply'] === null ? null : (string) $row['shop_reply'],
                'shop_reply_at' => $row['shop_reply_at'] === null ? null : (string) $row['shop_reply_at'],
                'company_name' => $row['company_name'] === null ? null : (string) $row['company_name'],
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
