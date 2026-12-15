<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Checkout\Model\SkinPool;

/**
 * Admin dropdown source for the checkout skin — lists every skin registered in
 * the SkinPool, so installing a skin add-on (e.g. the Shopify skin) makes it
 * appear as a selectable option with no extra config.
 */
class Skin implements OptionSourceInterface
{
    public function __construct(
        private readonly SkinPool $skinPool
    ) {
    }

    /**
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->skinPool->getLabels() as $code => $label) {
            $options[] = ['value' => $code, 'label' => __($label)];
        }
        return $options;
    }
}
