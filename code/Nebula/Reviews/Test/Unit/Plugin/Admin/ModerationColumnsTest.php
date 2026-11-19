<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Plugin\Admin;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Review\Model\ResourceModel\Review\Product\Collection;
use Nebula\Reviews\Plugin\Admin\ModerationColumns;
use PHPUnit\Framework\TestCase;

class ModerationColumnsTest extends TestCase
{
    public function testVerifiedFilterBecomesAWhereOnTheNullSafeExpression(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects(self::once())->method('where')->with('cond-sql');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('prepareSqlCondition')
            ->with('IFNULL(nr.is_verified, 0)', ['eq' => '0'])->willReturn('cond-sql');
        $collection = $this->collection($select, $connection);

        $proceed = static function () {
            self::fail('A joined filter must not reach the core filter list');
        };

        $result = (new ModerationColumns($this->resource()))
            ->aroundAddAttributeToFilter($collection, $proceed, 'nr.is_verified', ['eq' => '0']);

        self::assertSame($collection, $result);
    }

    public function testRatingFilterUsesTheStarsColumn(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects(self::once())->method('where')->with('stars-sql');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('prepareSqlCondition')
            ->with('nrv.stars', ['eq' => '4'])->willReturn('stars-sql');

        (new ModerationColumns($this->resource()))->aroundAddAttributeToFilter(
            $this->collection($select, $connection),
            static fn () => null,
            'nrv.stars',
            ['eq' => '4']
        );
    }

    public function testOtherFiltersGoToTheCoreCollection(): void
    {
        $collection = $this->collection($this->createMock(Select::class), $this->createMock(AdapterInterface::class));
        $seen = [];
        $proceed = static function (...$args) use (&$seen, $collection) {
            $seen = $args;

            return $collection;
        };

        (new ModerationColumns($this->resource()))->aroundAddAttributeToFilter($collection, $proceed, 'rt.status_id', ['eq' => 2]);

        self::assertSame(['rt.status_id', ['eq' => 2], 'inner'], $seen);
    }

    public function testBothJoinsAreAddedWhenTheAliasIsMissing(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('getPart')->with(Select::FROM)->willReturn(['rt' => []]);
        $select->expects(self::exactly(2))->method('joinLeft')->willReturnSelf();
        $inner = $this->createMock(Select::class);
        $inner->method('from')->willReturnSelf();
        $inner->method('group')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($inner);
        $collection = $this->collection($select, $connection);

        $plugin = new ModerationColumns($this->resource());
        self::assertSame($collection, $plugin->afterAddStoreData($collection, $collection));
    }

    public function testJoinIsSkippedWhenAlreadyThere(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('getPart')->with(Select::FROM)->willReturn(['rt' => [], 'nr' => []]);
        $select->expects(self::never())->method('joinLeft');
        $collection = $this->collection($select, $this->createMock(AdapterInterface::class));

        (new ModerationColumns($this->resource()))->afterAddStoreData($collection, $collection);
    }

    private function resource(): ResourceConnection
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }

    private function collection(Select $select, AdapterInterface $connection): Collection
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getConnection')->willReturn($connection);

        return $collection;
    }
}
