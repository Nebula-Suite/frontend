<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use Nebula\Reviews\Observer\SavePhotoModeration;
use PHPUnit\Framework\TestCase;

class SavePhotoModerationTest extends TestCase
{
    public function testTickedPhotosAreRejectedAndTheOthersCleared(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->expects(self::once())->method('saveRejected')->with(12, [3, 4, 5], [4]);

        (new SavePhotoModeration($photos))->execute($this->event([
            'review_id' => 12,
            'nebula_photo_ids' => ['3', '4', '5', '4', '0'],
            'nebula_photo_rejected' => ['4'],
        ]));
    }

    public function testNoTickedBoxMeansNoneRejected(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->expects(self::once())->method('saveRejected')->with(12, [3], []);

        (new SavePhotoModeration($photos))->execute($this->event(['review_id' => 12, 'nebula_photo_ids' => ['3']]));
    }

    public function testSaveWithoutTheFieldsetLeavesTheFlagsAlone(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->expects(self::never())->method('saveRejected');

        (new SavePhotoModeration($photos))->execute($this->event(['review_id' => 12, 'status_id' => 1]));
    }

    /**
     * @param array<string, mixed> $data
     * @return Observer
     */
    private function event(array $data): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setIdFieldName('review_id');
        $review->setData($data);

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
