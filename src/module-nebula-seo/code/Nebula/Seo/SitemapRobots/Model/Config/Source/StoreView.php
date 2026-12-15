<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Store views for the x-default select, with an empty option for "the website's default".
 */
class StoreView implements OptionSourceInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return list<array{value: string, label: string|\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('Default store view of the website')]];
        foreach ($this->storeManager->getStores() as $store) {
            $website = $this->storeManager->getWebsite($store->getWebsiteId());
            $options[] = [
                'value' => (string) $store->getId(),
                'label' => $website->getName() . ' / ' . $store->getName(),
            ];
        }

        return $options;
    }
}
