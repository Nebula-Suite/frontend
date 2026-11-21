<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\ViewModel\Admin;

use Magento\Backend\Model\UrlInterface;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use Nebula\Reviews\ViewModel\Admin\ReviewPhotos;
use PHPUnit\Framework\TestCase;

class ReviewPhotosTest extends TestCase
{
    public function testEveryPhotoIsListedWithAdminPreviewUrls(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->method('getForReview')->with(12)->willReturn([
            ['photo_id' => 3, 'review_id' => 12, 'token' => 'tok', 'width' => 800, 'height' => 600, 'is_rejected' => true],
        ]);
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );

        self::assertSame([[
            'id' => 3,
            'thumb' => 'nebula_reviews/photo/preview?photo=tok&size=thumb',
            'full' => 'nebula_reviews/photo/preview?photo=tok&size=full',
            'width' => 800,
            'height' => 600,
            'rejected' => true,
        ]], (new ReviewPhotos($photos, $url))->getPhotos(12));
    }

    public function testNewReviewHasNoPhotos(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->expects(self::never())->method('getForReview');

        self::assertSame([], (new ReviewPhotos($photos, $this->createMock(UrlInterface::class)))->getPhotos(0));
    }

    public function testFieldNamesMatchWhatTheSaveObserverReads(): void
    {
        $model = new ReviewPhotos($this->createMock(PhotoResource::class), $this->createMock(UrlInterface::class));

        self::assertSame(['nebula_photo_ids[]', 'nebula_photo_rejected[]'], [$model->shownField(), $model->rejectedField()]);
    }
}
