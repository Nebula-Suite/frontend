<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Reviews\Model\ResourceModel\CompanyMembers;
use PHPUnit\Framework\TestCase;

class CompanyMembersTest extends TestCase
{
    public function testWithoutB2bCoreTheCompanyNameIsNullAndNothingIsQueried(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(false);
        $connection->expects(self::never())->method('select');
        $connection->expects(self::never())->method('fetchOne');

        $members = $this->members($connection);

        self::assertNull($members->companyName(3));
        self::assertNull($members->companyOf(5));
        self::assertSame([], $members->memberIds(3));
    }

    public function testBlankNameIsNull(): void
    {
        self::assertNull($this->members($this->connection('   '))->companyName(3));
        self::assertNull($this->members($this->connection(false))->companyName(3));
    }

    public function testNameIsTrimmed(): void
    {
        self::assertSame('Acme BV', $this->members($this->connection(' Acme BV '))->companyName(3));
    }

    /**
     * @param string|false $name
     * @return AdapterInterface
     */
    private function connection(string|false $name): AdapterInterface
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(true);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($name);

        return $connection;
    }

    private function members(AdapterInterface $connection): CompanyMembers
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new CompanyMembers($resource);
    }
}
