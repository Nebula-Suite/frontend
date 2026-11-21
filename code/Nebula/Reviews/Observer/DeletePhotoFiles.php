<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;

/**
 * Removes a review's photo files when the review is deleted. The rows go with the review through
 * the foreign key; the files are read on review_delete_before and removed on review_delete_after,
 * so a delete that fails keeps them.
 */
class DeletePhotoFiles implements ObserverInterface
{
    private const TOKENS = '_nebula_photo_tokens';

    /**
     * @param PhotoResource $photos
     * @param Storage $storage
     */
    public function __construct(
        private readonly PhotoResource $photos,
        private readonly Storage $storage
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $review = $observer->getEvent()->getData('object');
        if (!$review instanceof Review || !$review->getId()) {
            return;
        }
        if ($observer->getEvent()->getName() === 'review_delete_before') {
            $review->setData(self::TOKENS, $this->photos->tokensForReview((int) $review->getId()));

            return;
        }
        foreach ((array) $review->getData(self::TOKENS) as $token) {
            if (is_string($token) && $this->storage->isToken($token)) {
                $this->storage->delete($token);
            }
        }
    }
}
