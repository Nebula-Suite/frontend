<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Checkout\Model\MarketingStylePool;

/**
 * Admin dropdown source for the marketing style preset — lists every preset
 * registered in the MarketingStylePool, so installing a skin add-on that adds
 * presets (e.g. the Shopify skin's `badges` / `cards`) makes them selectable with
 * no extra config.
 */
class MarketingStyle implements OptionSourceInterface
{
    public function __construct(
        private readonly MarketingStylePool $stylePool
    ) {
    }

    /**
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->stylePool->getLabels() as $code => $label) {
            $options[] = ['value' => $code, 'label' => __($label)];
        }
        return $options;
    }
}
