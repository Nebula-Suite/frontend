<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model;

use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Nebula\Reviews\Model\ParentProduct;
use PHPUnit\Framework\TestCase;

class ParentProductTest extends TestCase
{
    public function testVariantResolvesToItsParent(): void
    {
        self::assertSame(10, $this->parentProduct(parents: ['10'])->resolve(11));
    }

    public function testProductWithoutParentStaysItself(): void
    {
        self::assertSame(11, $this->parentProduct(parents: [])->resolve(11));
    }

    public function testVariantOfSeveralConfigurablesGoesToTheLowestParent(): void
    {
        self::assertSame(7, $this->parentProduct(parents: ['30', '7', '12'])->resolve(11));
    }

    public function testMembersAreTheProductAndAllItsVariants(): void
    {
        $parentProduct = $this->parentProduct(children: [0 => ['13' => '13', '11' => '11'], 1 => ['12' => '12']]);

        self::assertEqualsCanonicalizing([10, 11, 12, 13], $parentProduct->withChildren(10));
    }

    public function testMembersOfASimpleProductAreItself(): void
    {
        self::assertSame([5], $this->parentProduct(children: [])->withChildren(5));
    }

    /**
     * @param list<string> $parents
     * @param array<int, array<string, string>> $children
     */
    private function parentProduct(array $parents = [], array $children = []): ParentProduct
    {
        $configurable = $this->createStub(Configurable::class);
        $configurable->method('getParentIdsByChild')->willReturn($parents);
        $configurable->method('getChildrenIds')->willReturn($children);

        return new ParentProduct($configurable);
    }
}
