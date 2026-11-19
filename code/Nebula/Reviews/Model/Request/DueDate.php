<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

/**
 * When a review request falls due: the first shipment's creation time plus the store's delay.
 */
class DueDate
{
    public const DEFAULT_DAYS = 7;

    /**
     * @param string $shippedAt UTC 'Y-m-d H:i:s', as Magento stores shipment created_at
     * @param int $days delay in days; anything below 0 counts as 0
     * @return string UTC 'Y-m-d H:i:s'
     */
    public function compute(string $shippedAt, int $days): string
    {
        $date = new \DateTimeImmutable($shippedAt, new \DateTimeZone('UTC'));

        return $date->modify(sprintf('+%d days', max(0, $days)))->format('Y-m-d H:i:s');
    }
}
