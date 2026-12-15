<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Payment-badge icon style (matches the sets shipped by
 * siteation/magento2-icons-payment).
 */
class IconStyle implements OptionSourceInterface
{
    /**
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'default', 'label' => __('Default (card with mark)')],
            ['value' => 'flat', 'label' => __('Flat')],
            ['value' => 'mono', 'label' => __('Monochrome')],
        ];
    }
}
