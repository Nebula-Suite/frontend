<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Link\PurchasedFactory;
use Magento\Downloadable\Model\ResourceModel\Link\Purchased as PurchasedResource;
use Magento\Downloadable\Model\ResourceModel\Link\Purchased\Item\CollectionFactory as PurchasedItemCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Item;
use Magento\Store\Model\ScopeInterface;

/**
 * The chosen options of a placed order line as label/value text: variant, bundle choices, custom
 * options, then downloadable links. Bundle choices keep their stored order, as core's order pages
 * do, which can differ from the option order the cart and checkout summary use.
 *
 * An order keeps what was chosen in the item's product_options, not in the quote options core's
 * configuration helpers read, so this reads that array. Custom options carry the same value and
 * print_value pair as a cart line; bundle and link titles are stored as names.
 */
class OrderItemOptions implements ArgumentInterface
{
    public function __construct(
        private readonly PurchasedFactory $purchasedFactory,
        private readonly PurchasedResource $purchasedResource,
        private readonly PurchasedItemCollectionFactory $purchasedItemCollectionFactory,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param Item $item a visible order item
     * @return list<array{label: string, value: string}>
     */
    public function lines(Item $item): array
    {
        $options = $item->getProductOptions() ?: [];

        $lines = [];
        foreach ($options['attributes_info'] ?? [] as $option) {
            $lines[] = OptionText::line($option);
        }
        foreach ($options['bundle_options'] ?? [] as $option) {
            $lines[] = $this->bundleLine($item, $option);
        }
        foreach ([...$options['options'] ?? [], ...$options['additional_options'] ?? []] as $option) {
            $lines[] = OptionText::line($option);
        }
        if ($item->getProductType() === 'downloadable') {
            $links = $this->linkLine($item);
            if ($links) {
                $lines[] = $links;
            }
        }

        return $lines;
    }

    /**
     * @param Item $item the bundle order item, whose order formats the prices
     * @param array<string, mixed> $option one bundle option with its chosen selections
     * @return array{label: string, value: string} "qty x name price" per selection, as core prints it
     */
    private function bundleLine(Item $item, array $option): array
    {
        $order = $item->getOrder();
        $selections = [];
        foreach ((array) ($option['value'] ?? []) as $selection) {
            $text = (float) ($selection['qty'] ?? 0) . ' x ' . OptionText::fromName((string) ($selection['title'] ?? ''));
            if (isset($selection['price'])) {
                $text .= ' ' . $order->formatPriceTxt((float) $selection['price']);
            }
            $selections[] = $text;
        }

        return ['label' => OptionText::fromName((string) ($option['label'] ?? '')), 'value' => implode(', ', $selections)];
    }

    /**
     * @param Item $item a downloadable order item
     * @return array{label: string, value: string}|null the links bought, titled as core titles them
     */
    private function linkLine(Item $item): ?array
    {
        $titles = [];
        $collection = $this->purchasedItemCollectionFactory->create()->addFieldToFilter('order_item_id', $item->getId());
        foreach ($collection as $link) {
            $titles[] = OptionText::fromName((string) $link->getLinkTitle());
        }
        if (!$titles) {
            return null;
        }

        $purchased = $this->purchasedFactory->create();
        $this->purchasedResource->load($purchased, $item->getId(), 'order_item_id');
        $sectionTitle = (string) $purchased->getLinkSectionTitle();
        if ($sectionTitle === '') {
            $sectionTitle = (string) $this->scopeConfig->getValue(
                Link::XML_PATH_LINKS_TITLE,
                ScopeInterface::SCOPE_STORE,
                $item->getStoreId()
            );
        }

        return ['label' => OptionText::fromName($sectionTitle), 'value' => implode(', ', $titles)];
    }
}
