<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Reviews;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Review\Model\Review;
use Nebula\Seo\RichSnippets\Model\Reviews\UnratedReviewCount;
use PHPUnit\Framework\TestCase;

class UnratedReviewCountTest extends TestCase
{
    public function testCountsApprovedProductReviewsWithoutAVoteForTheStoreView(): void
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'join', 'joinLeft', 'columns'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $wheres = [];
        $select->method('where')->willReturnCallback(
            static function (string $condition, mixed $value = null) use ($select, &$wheres): Select {
                $wheres[$condition] = $value;

                return $select;
            }
        );
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->expects(self::once())->method('fetchOne')->with($select)->willReturn('3');
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        self::assertSame(3, (new UnratedReviewCount($resource))->get(2));
        self::assertSame(
            [
                'entity.entity_code = ?' => Review::ENTITY_PRODUCT_CODE,
                'review.status_id = ?' => Review::STATUS_APPROVED,
                'store.store_id = ?' => 2,
                'vote.vote_id IS NULL' => null,
            ],
            $wheres
        );
    }
}
