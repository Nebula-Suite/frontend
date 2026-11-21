<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;

/**
 * Saves which photos the shop rejected, from the photo fieldset on the admin review form
 * (`nebula_photo_ids[]` lists the photos shown, `nebula_photo_rejected[]` the ticked ones).
 * Adminhtml only. A save without the fieldset (a mass status update) leaves the flags alone.
 */
class SavePhotoModeration implements ObserverInterface
{
    public const SHOWN = 'nebula_photo_ids';
    public const REJECTED = 'nebula_photo_rejected';

    /**
     * @param PhotoResource $photos
     */
    public function __construct(
        private readonly PhotoResource $photos
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$review->getId() || !$review->hasData(self::SHOWN)) {
            return;
        }
        $this->photos->saveRejected(
            (int) $review->getId(),
            $this->ids($review->getData(self::SHOWN)),
            $this->ids($review->getData(self::REJECTED))
        );
    }

    /**
     * @param mixed $value
     * @return list<int>
     */
    private function ids(mixed $value): array
    {
        $ids = array_map('intval', is_array($value) ? array_values($value) : []);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
