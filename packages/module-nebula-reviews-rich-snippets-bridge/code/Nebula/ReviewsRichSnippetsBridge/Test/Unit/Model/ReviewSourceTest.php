<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\ReviewsRichSnippetsBridge\Test\Unit\Model;

use Nebula\Reviews\Api\ProductReviewsInterface;
use Nebula\ReviewsRichSnippetsBridge\Model\ReviewSource;
use Nebula\RichSnippets\Model\Reviews\NativeReviewSource;
use PHPUnit\Framework\TestCase;

class ReviewSourceTest extends TestCase
{
    public function testReviewsComeFromNebulaReviewsInRichSnippetsShape(): void
    {
        $productReviews = $this->createMock(ProductReviewsInterface::class);
        $productReviews->expects(self::once())->method('getApproved')->with(7, 1, 3)->willReturn([[
            'author' => 'Anna at Bouwbedrijf Jansen',
            'date' => '2026-11-01',
            'title' => 'Strak',
            'body' => 'Mooi gelegd.',
            'rating' => 4.5,
            'verified' => true,
        ]]);
        $source = new ReviewSource($this->createMock(NativeReviewSource::class), $productReviews);

        self::assertSame([[
            'author' => 'Anna at Bouwbedrijf Jansen',
            'date' => '2026-11-01',
            'title' => 'Strak',
            'body' => 'Mooi gelegd.',
            'rating' => 4.5,
        ]], $source->getReviews(7, 1, 3));
    }

    public function testSummaryStaysNative(): void
    {
        $native = $this->createMock(NativeReviewSource::class);
        $native->method('getSummary')->with(7, 1)->willReturn(['rating' => 4.0, 'count' => 2]);
        $source = new ReviewSource($native, $this->createMock(ProductReviewsInterface::class));

        self::assertSame(['rating' => 4.0, 'count' => 2], $source->getSummary(7, 1));
    }
}
