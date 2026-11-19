<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;

/**
 * Status filter options of the review request queue grid.
 */
class RequestStatus implements OptionSourceInterface
{
    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => RequestQueue::PENDING, 'label' => __('Pending')],
            ['value' => RequestQueue::SENT, 'label' => __('Sent')],
            ['value' => RequestQueue::SKIPPED, 'label' => __('Skipped')],
            ['value' => RequestQueue::FAILED, 'label' => __('Failed')],
        ];
    }
}
