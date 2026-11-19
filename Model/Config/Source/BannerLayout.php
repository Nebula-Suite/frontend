<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Banner layouts a store view can pick. The values are the CSS contract of module.css.
 */
class BannerLayout implements OptionSourceInterface
{
    public const BAR = 'bar';
    public const BOX = 'box';
    public const CORNER = 'corner';

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::BAR, 'label' => __('Bar (full width)')],
            ['value' => self::BOX, 'label' => __('Box (centred card)')],
            ['value' => self::CORNER, 'label' => __('Corner (compact card)')],
        ];
    }
}
