<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use PHPUnit\Framework\TestCase;

class ReviewMetaTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>, list<string>}> */
    private array $writes = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** @var list<array{string, array<string, mixed>, array<string, mixed>}> */
    private array $updates = [];

    /** @var list<array{string, array<string, mixed>}> */
    private array $inserts = [];

    private int $updated = 0;

    public function testReplyIsTrimmedAndTimestamped(): void
    {
        $this->meta()->saveReply(12, "  Thanks, we fixed it.  \n");

        [$table, $data, $update] = $this->writes[0];
        self::assertSame('nebula_review', $table);
        self::assertSame(12, $data['review_id']);
        self::assertSame('Thanks, we fixed it.', $data['shop_reply']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['shop_reply_at']);
        self::assertSame(['shop_reply', 'shop_reply_at'], $update);
    }

    public function testEmptyReplyClearsReplyButLeavesVerifiedAlone(): void
    {
        $this->meta()->saveReply(12, '   ');

        [, $data, $update] = $this->writes[0];
        self::assertNull($data['shop_reply']);
        self::assertNull($data['shop_reply_at']);
        self::assertNotContains('is_verified', $update);
    }

    public function testVerifiedSaveLeavesTheReplyAlone(): void
    {
        $this->meta()->saveVerified(12, 120);
        $this->meta()->saveVerified(13, null);

        self::assertSame(['review_id' => 12, 'is_verified' => 1, 'order_id' => 120], $this->writes[0][1]);
        self::assertSame(['review_id' => 13, 'is_verified' => 0, 'order_id' => null], $this->writes[1][1]);
        self::assertSame(['is_verified', 'order_id'], $this->writes[0][2]);
    }

    public function testCompanySaveUpdatesTheExistingRowWithoutTouchingFlagAndReply(): void
    {
        $this->updated = 1;

        $this->meta()->saveCompany(12, 3, 'Acme BV', 7);

        self::assertSame(
            ['company_id' => 3, 'company_name' => 'Acme BV', 'company_product_id' => 7],
            $this->updates[0][1]
        );
        self::assertSame(['review_id = ?' => 12], $this->updates[0][2]);
        self::assertSame([], $this->inserts);
    }

    public function testCompanySaveInsertsWhenTheReviewHasNoRowYet(): void
    {
        $this->meta()->saveCompany(12, 3, null, 7);

        self::assertSame(
            ['review_id' => 12, 'company_id' => 3, 'company_name' => null, 'company_product_id' => 7],
            $this->inserts[0][1]
        );
    }

    public function testReadsReplyAndFlagPerReview(): void
    {
        $this->rows = [
            [
                'review_id' => '12',
                'is_verified' => '1',
                'shop_reply' => 'Thanks',
                'shop_reply_at' => '2026-11-03 10:00:00',
                'company_name' => 'Acme BV',
            ],
            ['review_id' => '13', 'is_verified' => '0', 'shop_reply' => null, 'shop_reply_at' => null, 'company_name' => null],
        ];

        self::assertSame(
            [
                12 => [
                    'is_verified' => true,
                    'shop_reply' => 'Thanks',
                    'shop_reply_at' => '2026-11-03 10:00:00',
                    'company_name' => 'Acme BV',
                ],
                13 => ['is_verified' => false, 'shop_reply' => null, 'shop_reply_at' => null, 'company_name' => null],
            ],
            $this->meta()->getByReviewIds([12, 13])
        );
        self::assertSame([], $this->meta()->getByReviewIds([]));
    }

    private function meta(): ReviewMeta
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(fn () => $this->rows);
        $connection->method('insertOnDuplicate')->willReturnCallback(
            function (string $table, array $data, array $update): int {
                $this->writes[] = [$table, $data, $update];

                return 1;
            }
        );
        $connection->method('update')->willReturnCallback(
            function (string $table, array $data, array $where): int {
                $this->updates[] = [$table, $data, $where];

                return $this->updated;
            }
        );
        $connection->method('insert')->willReturnCallback(
            function (string $table, array $data): int {
                $this->inserts[] = [$table, $data];

                return 1;
            }
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new ReviewMeta($resource);
    }
}
