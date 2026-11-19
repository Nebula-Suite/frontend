<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Plugin\Admin;

use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\Plugin\Admin\ShopReplyFormData;
use PHPUnit\Framework\TestCase;

class ShopReplyFormDataTest extends TestCase
{
    public function testStoredReplyIsAddedToTheFormData(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->method('getByReviewIds')->with([7])->willReturn(
            [7 => ['is_verified' => true, 'shop_reply' => 'Thanks', 'shop_reply_at' => '2026-11-19 10:00:00']]
        );

        $result = (new ShopReplyFormData($meta))->afterGetData($this->provider(), ['id' => '7', 'title' => 'T']);

        self::assertSame('Thanks', $result['shop_reply']);
        self::assertSame('T', $result['title']);
    }

    public function testReviewWithoutAMetaRowGetsAnEmptyReply(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->method('getByReviewIds')->willReturn([]);

        $result = (new ShopReplyFormData($meta))->afterGetData($this->provider(), ['id' => 7]);

        self::assertSame('', $result['shop_reply']);
    }

    public function testEmptyFormDataIsLeftAlone(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('getByReviewIds');

        self::assertSame([], (new ShopReplyFormData($meta))->afterGetData($this->provider(), []));
    }

    private function provider(): object
    {
        return new \stdClass();
    }
}
