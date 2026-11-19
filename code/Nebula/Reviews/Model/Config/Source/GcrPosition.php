<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where Google shows the survey opt-in on the success page (`opt_in_style`).
 */
class GcrPosition implements OptionSourceInterface
{
    public const DEFAULT = 'CENTER_DIALOG';
    public const STYLES = [
        'CENTER_DIALOG',
        'BOTTOM_RIGHT_DIALOG',
        'BOTTOM_LEFT_DIALOG',
        'TOP_RIGHT_DIALOG',
        'TOP_LEFT_DIALOG',
        'BOTTOM_TRAY',
    ];

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'CENTER_DIALOG', 'label' => __('Centre of the page')],
            ['value' => 'BOTTOM_RIGHT_DIALOG', 'label' => __('Bottom right')],
            ['value' => 'BOTTOM_LEFT_DIALOG', 'label' => __('Bottom left')],
            ['value' => 'TOP_RIGHT_DIALOG', 'label' => __('Top right')],
            ['value' => 'TOP_LEFT_DIALOG', 'label' => __('Top left')],
            ['value' => 'BOTTOM_TRAY', 'label' => __('Tray along the bottom')],
        ];
    }
}
