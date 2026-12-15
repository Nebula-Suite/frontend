<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Sitemap;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Nebula\Seo\SitemapRobots\Model\Sitemap\Status;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    private AdapterInterface $connection;
    private Status $status;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $this->status = new Status($resource);
    }

    public function testSuccessStoresCountsAndClearsTheError(): void
    {
        $this->connection->expects($this->once())->method('insertOnDuplicate')->with(
            Status::TABLE,
            $this->callback(static fn (array $row): bool => $row['sitemap_id'] === 3
                && $row['url_count'] === 120
                && $row['hreflang_enabled'] === 1
                && $row['last_error'] === null
                && $row['generated_at'] !== null),
            ['url_count', 'hreflang_enabled', 'generated_at', 'last_error']
        );

        $this->status->recordSuccess(3, 120, true);
    }

    public function testErrorKeepsTheCountsOfTheLastGoodRun(): void
    {
        $this->connection->expects($this->once())->method('insertOnDuplicate')->with(
            Status::TABLE,
            ['sitemap_id' => 3, 'last_error' => 'boom'],
            ['last_error']
        );

        $this->status->recordError(3, 'boom');
    }

    public function testAnErrorMessageIsCutToFitTheRow(): void
    {
        $this->connection->expects($this->once())->method('insertOnDuplicate')->with(
            Status::TABLE,
            $this->callback(static fn (array $row): bool => strlen($row['last_error']) === 1000),
            ['last_error']
        );

        $this->status->recordError(3, str_repeat('x', 5000));
    }

    public function testAnUnsavedSitemapWritesNothing(): void
    {
        $this->connection->expects($this->never())->method('insertOnDuplicate');

        $this->status->recordSuccess(0, 5, false);
    }
}
