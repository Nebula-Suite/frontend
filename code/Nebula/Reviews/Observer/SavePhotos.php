<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Review\Model\Review;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\Photo\Upload;

/**
 * Stores the photos posted with a storefront review once the review has an id. Frontend area only,
 * after the global observers, so a review the company rule refuses never gets photos.
 */
class SavePhotos implements ObserverInterface
{
    /**
     * @param Upload $upload
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Upload $upload,
        private readonly StoreManagerInterface $storeManager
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
        $this->upload->store((int) $review->getId(), (int) $this->storeManager->getStore()->getId());
    }
}
