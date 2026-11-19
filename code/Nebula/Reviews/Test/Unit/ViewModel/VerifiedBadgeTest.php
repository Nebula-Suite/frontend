<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\ViewModel;

use Magento\Framework\DataObject;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Nebula\Reviews\Model\AuthorName;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\ViewModel\VerifiedBadge;
use PHPUnit\Framework\TestCase;

class VerifiedBadgeTest extends TestCase
{
    public function testOneLookupForAllReviewsOnThePage(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())
            ->method('getByReviewIds')
            ->with([4, 7, 9])
            ->willReturn([
                4 => ['is_verified' => true, 'shop_reply' => null, 'shop_reply_at' => null],
                7 => ['is_verified' => false, 'shop_reply' => 'Thanks', 'shop_reply_at' => '2026-11-04 10:00:00'],
            ]);

        $badge = new VerifiedBadge($meta, $this->createStub(DesignInterface::class), new AuthorName(), $this->createStub(StoreManagerInterface::class));
        $badge->load([$this->review(4), $this->review(7), $this->review(9)]);

        self::assertTrue($badge->isVerified(4));
        self::assertFalse($badge->isVerified(7));
        self::assertFalse($badge->isVerified(9), 'A review without a nebula_review row is unverified.');
    }

    public function testAuthorAddsTheStoredCompany(): void
    {
        $meta = $this->createStub(ReviewMeta::class);
        $meta->method('getByReviewIds')->willReturn([
            4 => ['is_verified' => true, 'shop_reply' => null, 'shop_reply_at' => null, 'company_name' => 'Acme BV'],
            7 => ['is_verified' => false, 'shop_reply' => null, 'shop_reply_at' => null, 'company_name' => null],
        ]);
        $badge = new VerifiedBadge($meta, $this->createStub(DesignInterface::class), new AuthorName(), $this->createStub(StoreManagerInterface::class));
        $reviews = [
            new DataObject(['id' => 4, 'nickname' => 'Anna']),
            new DataObject(['id' => 7, 'nickname' => 'Bram']),
        ];
        $badge->load($reviews);

        self::assertSame('Anna at Acme BV', $badge->author($reviews[0]));
        self::assertSame('Bram', $badge->author($reviews[1]));
    }

    public function testUnloadedReviewIsUnverified(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('getByReviewIds');

        $badge = new VerifiedBadge($meta, $this->createStub(DesignInterface::class), new AuthorName(), $this->createStub(StoreManagerInterface::class));
        $badge->load([]);

        self::assertFalse($badge->isVerified(4));
    }

    public function testSecondLoadOnlyAsksForNewReviews(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::exactly(2))
            ->method('getByReviewIds')
            ->willReturnCallback(static fn (array $ids): array => array_fill_keys(
                $ids,
                ['is_verified' => true, 'shop_reply' => null, 'shop_reply_at' => null]
            ));

        $badge = new VerifiedBadge($meta, $this->createStub(DesignInterface::class), new AuthorName(), $this->createStub(StoreManagerInterface::class));
        $badge->load([$this->review(4)]);
        $badge->load([$this->review(4), $this->review(5)]);

        self::assertTrue($badge->isVerified(5));
    }

    public function testReplyIsTrimmedAndEmptyWhenAbsent(): void
    {
        $meta = $this->createStub(ReviewMeta::class);
        $meta->method('getByReviewIds')->willReturn([
            4 => ['is_verified' => false, 'shop_reply' => "  Thanks!\n", 'shop_reply_at' => '2026-11-04 10:00:00'],
            7 => ['is_verified' => true, 'shop_reply' => null, 'shop_reply_at' => null],
        ]);

        $badge = new VerifiedBadge($meta, $this->createStub(DesignInterface::class), new AuthorName(), $this->createStub(StoreManagerInterface::class));
        $badge->load([$this->review(4), $this->review(7), $this->review(9)]);

        self::assertSame('Thanks!', $badge->getReply(4));
        self::assertSame('', $badge->getReply(7));
        self::assertSame('', $badge->getReply(9));
    }

    public function testStoreNameIsTheFrontendName(): void
    {
        $store = $this->createStub(\Magento\Store\Model\Store::class);
        $store->method('getFrontendName')->willReturn('Acme Lighting');
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStore')->willReturn($store);

        $badge = new VerifiedBadge($this->createStub(ReviewMeta::class), $this->createStub(DesignInterface::class), new AuthorName(), $manager);

        self::assertSame('Acme Lighting', $badge->getStoreName());
    }

    public function testNftChildThemeIsSupported(): void
    {
        $nft = $this->theme('Nebula/Nft', null);

        self::assertTrue($this->badgeOnTheme($this->theme('Acme/NftChild', $nft))->isSupportedTheme());
    }

    public function testOtherThemeKeepsItsOwnList(): void
    {
        $luma = $this->theme('Magento/luma', $this->theme('Magento/blank', null));

        self::assertFalse($this->badgeOnTheme($luma)->isSupportedTheme());
    }

    private function theme(string $code, ?ThemeInterface $parent): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn($code);
        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }

    private function badgeOnTheme(ThemeInterface $theme): VerifiedBadge
    {
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        return new VerifiedBadge(
            $this->createStub(ReviewMeta::class),
            $design,
            new AuthorName(),
            $this->createStub(StoreManagerInterface::class),
            ['Nebula/Nft' => true]
        );
    }

    private function review(int $id): DataObject
    {
        return new DataObject(['id' => $id]);
    }
}
