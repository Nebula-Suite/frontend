<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\Simple;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\DataObject;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Nebula\Seo\RichSnippets\Model\ProductRelations;
use PHPUnit\Framework\TestCase;

class ProductRelationsTest extends TestCase
{
    public function testConfigurableVariantsAndAttributes(): void
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getAttributeCode')->willReturn('dikte');
        // A configurable attribute row: getProductAttribute() and getLabel() are its magic getters.
        $configurable = new DataObject(['product_attribute' => $attribute, 'label' => 'Dikte']);

        $type = $this->createStub(Configurable::class);
        $type->method('getConfigurableAttributes')->willReturn([$configurable]);
        $type->method('getUsedProducts')->willReturn([$this->child(11), $this->child(12, 2), $this->child(13)]);

        $variants = (new ProductRelations())->variants($this->parent($type));

        self::assertSame([['code' => 'dikte', 'label' => 'Dikte']], $variants['attributes'] ?? null);
        self::assertSame([11, 13], array_map(static fn (Product $p): int => (int) $p->getId(), $variants['products']));
    }

    public function testOtherTypesHaveNoVariants(): void
    {
        self::assertNull((new ProductRelations())->variants($this->parent($this->createStub(Simple::class))));
        self::assertSame([], (new ProductRelations())->items($this->parent($this->createStub(Simple::class))));
    }

    public function testGroupedItemsEachOnceAndCapped(): void
    {
        $children = [$this->child(5), $this->child(5)];
        for ($id = 100; $id < 100 + ProductRelations::MAX_ITEMS + 5; $id++) {
            $children[] = $this->child($id);
        }
        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProducts')->willReturn($children);

        $items = (new ProductRelations())->items($this->parent($type));

        self::assertCount(ProductRelations::MAX_ITEMS, $items);
        self::assertSame(5, (int) $items[0]->getId());
        self::assertSame(100, (int) $items[1]->getId());
    }

    private function parent(object $type): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($type);

        return $product;
    }

    private function child(int $id, int $status = 1): Product
    {
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn($id);
        $child->method('getStatus')->willReturn($status);

        return $child;
    }
}
