<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\CookieConsent\Cron\PurgeLog;
use Nebula\CookieConsent\Model\Config;
use PHPUnit\Framework\TestCase;

class ConsentLogPurgeTest extends TestCase
{
    public function testDeletesRowsPastTheWindowInBatches(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('limit')->willReturnSelf();
        $select->expects(self::atLeastOnce())->method('where')->with(
            'created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
            30
        )->willReturnSelf();

        $full = range(1, PurgeLog::BATCH);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturnOnConsecutiveCalls($full, [PurgeLog::BATCH + 1]);
        $connection->expects(self::exactly(2))->method('delete')->willReturnCallback(
            static fn (string $table, array $where) => count($where['log_id IN (?)'])
        );

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $config = $this->createStub(Config::class);
        $config->method('getLogRetentionDays')->willReturn(30);

        self::assertSame(PurgeLog::BATCH + 1, (new PurgeLog($resource, $config))->execute());
    }
}
