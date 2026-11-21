<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Review\Model\Review;

/**
 * Rows of nebula_review_photo. Every storefront read joins the review and requires it approved and
 * visible in the store view, so a pending or rejected review never shows a photo whatever URL is
 * asked for.
 *
 * @phpstan-type PhotoRow array{photo_id: int, review_id: int, token: string, width: int, height: int, is_rejected: bool}
 */
class Photo
{
    private const TABLE = 'nebula_review_photo';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param int $reviewId
     * @param string $token
     * @param int $width
     * @param int $height
     * @param int $position
     * @return void
     */
    public function add(int $reviewId, string $token, int $width, int $height, int $position): void
    {
        $this->connection()->insert($this->table(), [
            'review_id' => $reviewId,
            'token' => $token,
            'width' => $width,
            'height' => $height,
            'position' => $position,
        ]);
    }

    /**
     * Photos the storefront may show, per review.
     *
     * @param list<int> $reviewIds
     * @param int $storeId
     * @return array<int, list<PhotoRow>>
     */
    public function getVisible(array $reviewIds, int $storeId): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $select = $this->visibleSelect($storeId)->where('p.review_id IN (?)', $reviewIds);
        $grouped = [];
        foreach ($this->connection()->fetchAll($select) as $row) {
            $photo = $this->map($row);
            $grouped[$photo['review_id']][] = $photo;
        }

        return $grouped;
    }

    /**
     * @param string $token
     * @param int $storeId
     * @return bool whether the storefront may serve this photo
     */
    public function isVisible(string $token, int $storeId): bool
    {
        $select = $this->visibleSelect($storeId)->where('p.token = ?', $token)->limit(1);

        return $this->connection()->fetchOne($select) !== false;
    }

    /**
     * Every photo of a review, rejected ones included, for the admin.
     *
     * @param int $reviewId
     * @return list<PhotoRow>
     */
    public function getForReview(int $reviewId): array
    {
        $select = $this->connection()->select()
            ->from(['p' => $this->table()])
            ->where('p.review_id = ?', $reviewId)
            ->order(['p.position ASC', 'p.photo_id ASC']);

        return array_map(fn (array $row): array => $this->map($row), $this->connection()->fetchAll($select));
    }

    /**
     * @param string $token
     * @return bool
     */
    public function exists(string $token): bool
    {
        $select = $this->connection()->select()
            ->from($this->table(), ['photo_id'])
            ->where('token = ?', $token)
            ->limit(1);

        return $this->connection()->fetchOne($select) !== false;
    }

    /**
     * @param int $reviewId
     * @return list<string>
     */
    public function tokensForReview(int $reviewId): array
    {
        $select = $this->connection()->select()
            ->from($this->table(), ['token'])
            ->where('review_id = ?', $reviewId);

        return array_map('strval', $this->connection()->fetchCol($select));
    }

    /**
     * Sets the rejected flag for the given photos of one review; ids of other reviews are ignored.
     *
     * @param int $reviewId
     * @param list<int> $photoIds every photo the admin form showed
     * @param list<int> $rejectedIds the ones ticked as rejected
     * @return void
     */
    public function saveRejected(int $reviewId, array $photoIds, array $rejectedIds): void
    {
        if ($photoIds === []) {
            return;
        }
        $rejected = array_values(array_intersect($photoIds, $rejectedIds));
        $kept = array_values(array_diff($photoIds, $rejected));
        $connection = $this->connection();
        if ($rejected !== []) {
            $connection->update(
                $this->table(),
                ['is_rejected' => 1],
                ['review_id = ?' => $reviewId, 'photo_id IN (?)' => $rejected]
            );
        }
        if ($kept !== []) {
            $connection->update(
                $this->table(),
                ['is_rejected' => 0],
                ['review_id = ?' => $reviewId, 'photo_id IN (?)' => $kept]
            );
        }
    }

    /**
     * @param int $storeId
     * @return \Magento\Framework\DB\Select
     */
    private function visibleSelect(int $storeId): \Magento\Framework\DB\Select
    {
        return $this->connection()->select()
            ->from(['p' => $this->table()])
            ->join(['r' => $this->resource->getTableName('review')], 'r.review_id = p.review_id', [])
            ->join(['rs' => $this->resource->getTableName('review_store')], 'rs.review_id = p.review_id', [])
            ->where('r.status_id = ?', Review::STATUS_APPROVED)
            ->where('rs.store_id = ?', $storeId)
            ->where('p.is_rejected = 0')
            ->order(['p.review_id ASC', 'p.position ASC', 'p.photo_id ASC']);
    }

    /**
     * @param array<string, mixed> $row
     * @return PhotoRow
     */
    private function map(array $row): array
    {
        return [
            'photo_id' => (int) $row['photo_id'],
            'review_id' => (int) $row['review_id'],
            'token' => (string) $row['token'],
            'width' => (int) $row['width'],
            'height' => (int) $row['height'],
            'is_rejected' => (bool) $row['is_rejected'],
        ];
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
