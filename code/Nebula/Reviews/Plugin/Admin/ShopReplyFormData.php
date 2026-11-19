<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin\Admin;

use Nebula\Reviews\Model\ResourceModel\ReviewMeta;

/**
 * Adds the stored shop reply to the Nebula Admin review edit form. Saving is done by
 * Observer\SaveShopReply from the same `shop_reply` field.
 */
class ShopReplyFormData
{
    public function __construct(
        private readonly ReviewMeta $reviewMeta
    ) {
    }

    /**
     * @param \Nebula\Theme\Model\DataProvider\ReviewFormProvider $subject
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function afterGetData(object $subject, array $result): array
    {
        if (empty($result['id'])) {
            return $result;
        }

        $reviewId = (int) $result['id'];
        $result['shop_reply'] = $this->reviewMeta->getByReviewIds([$reviewId])[$reviewId]['shop_reply'] ?? '';

        return $result;
    }
}
