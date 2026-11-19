<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Nebula\Reviews\Model\ParentProduct;
use Nebula\Reviews\Model\Request\ProductPicker;
use PHPUnit\Framework\TestCase;

class ProductPickerTest extends TestCase
{
    public function testLinksAVariantToItsParentOnceAndSkipsChildLines(): void
    {
        $configurable = $this->createMock(Configurable::class);
        $configurable->method('getParentIdsByChild')->willReturnMap([
            [7, []],
            [71, [7]],
            [72, [7]],
            [9, []],
        ]);
        $order = $this->createMock(OrderInterface::class);
        $order->method('getItems')->willReturn([
            $this->item(7, null),
            $this->item(71, 1),
            $this->item(72, null),
            $this->item(9, null),
        ]);

        self::assertSame([7, 9], (new ProductPicker(new ParentProduct($configurable)))->pick($order));
    }

    private function item(int $productId, ?int $parentItemId): OrderItemInterface
    {
        $item = $this->createMock(OrderItemInterface::class);
        $item->method('getProductId')->willReturn($productId);
        $item->method('getParentItemId')->willReturn($parentItemId);

        return $item;
    }
}
