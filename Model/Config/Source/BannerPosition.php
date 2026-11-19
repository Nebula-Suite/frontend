<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where the banner sits. A bar only uses the edge (top or bottom); a box is centred on a plain
 * edge and sits in the chosen corner otherwise; a corner card without a side goes to the end.
 */
class BannerPosition implements OptionSourceInterface
{
    public const BOTTOM = 'bottom';
    public const TOP = 'top';
    public const BOTTOM_START = 'bottom-start';
    public const BOTTOM_END = 'bottom-end';
    public const TOP_START = 'top-start';
    public const TOP_END = 'top-end';

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::BOTTOM, 'label' => __('Bottom')],
            ['value' => self::TOP, 'label' => __('Top')],
            ['value' => self::BOTTOM_START, 'label' => __('Bottom, start side')],
            ['value' => self::BOTTOM_END, 'label' => __('Bottom, end side')],
            ['value' => self::TOP_START, 'label' => __('Top, start side')],
            ['value' => self::TOP_END, 'label' => __('Top, end side')],
        ];
    }
}
