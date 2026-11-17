<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Which Siteation StoreInfo USPs location to show in the checkout footer. Mirrors
 * the locations the StoreInfo USPs module stores rows under.
 */
class UspLocation implements OptionSourceInterface
{
    /**
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'footer', 'label' => __('Footer')],
            ['value' => 'cart', 'label' => __('Cart')],
            ['value' => 'header', 'label' => __('Header')],
            ['value' => 'product', 'label' => __('Product')],
            ['value' => 'category', 'label' => __('Category')],
            ['value' => 'custom_1', 'label' => __('Custom 1')],
            ['value' => 'custom_2', 'label' => __('Custom 2')],
        ];
    }
}
