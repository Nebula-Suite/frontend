<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots;

use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface as Resolver;
use Nebula\Seo\SitemapRobots\Model\Robots\EntityRobotsResolver;
use PHPUnit\Framework\TestCase;

class EntityRobotsResolverTest extends TestCase
{
    /**
     * @param mixed $productValue Raw nebula_robots of product 10 in store 3.
     * @param mixed $categoryValue Raw nebula_robots of category 10 in store 3.
     * @param mixed $cmsValue nebula_robots column of CMS page 10.
     */
    private function resolver(mixed $productValue, mixed $categoryValue, mixed $cmsValue): EntityRobotsResolver
    {
        $fallback = $this->createStub(Resolver::class);
        $fallback->method('resolve')->willReturnCallback(
            static fn (string $type, int $id, int $storeId) => 'DEFAULT:' . $type . ':' . $id . ':' . $storeId
        );

        $product = $this->createStub(ProductResource::class);
        $product->method('getAttributeRawValue')->willReturnCallback(
            static fn ($id, $code, $storeId) => $id === 10 && $code === 'nebula_robots' && $storeId === 3
                ? $productValue : false
        );
        $category = $this->createStub(CategoryResource::class);
        $category->method('getAttributeRawValue')->willReturnCallback(
            static fn ($id, $code, $storeId) => $id === 10 && $code === 'nebula_robots' && $storeId === 3
                ? $categoryValue : false
        );

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($cmsValue);
        $resourceConnection = $this->createStub(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        return new EntityRobotsResolver($fallback, $product, $category, $resourceConnection);
    }

    public function testTheEntityValueWins(): void
    {
        $resolver = $this->resolver('NOINDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,NOFOLLOW');

        $this->assertSame('NOINDEX,FOLLOW', $resolver->resolve(Resolver::ENTITY_PRODUCT, 10, 3));
        $this->assertSame('INDEX,NOFOLLOW', $resolver->resolve(Resolver::ENTITY_CATEGORY, 10, 3));
        $this->assertSame('NOINDEX,NOFOLLOW', $resolver->resolve(Resolver::ENTITY_CMS_PAGE, 10, 3));
    }

    public function testEmptyMissingOrUnknownFallsBackToTheDefault(): void
    {
        $resolver = $this->resolver('', 'noindex', null);

        $this->assertSame('DEFAULT:catalog_product:10:3', $resolver->resolve(Resolver::ENTITY_PRODUCT, 10, 3));
        $this->assertSame('DEFAULT:catalog_category:10:3', $resolver->resolve(Resolver::ENTITY_CATEGORY, 10, 3));
        $this->assertSame('DEFAULT:cms_page:10:3', $resolver->resolve(Resolver::ENTITY_CMS_PAGE, 10, 3));
        $this->assertSame('DEFAULT:catalog_product:11:3', $resolver->resolve(Resolver::ENTITY_PRODUCT, 11, 3));
        $this->assertSame('DEFAULT:landing_page:10:3', $resolver->resolve('landing_page', 10, 3));
    }

    public function testTheStoreViewIsPassedThrough(): void
    {
        $resolver = $this->resolver('NOINDEX,FOLLOW', '', null);

        $this->assertSame('DEFAULT:catalog_product:10:4', $resolver->resolve(Resolver::ENTITY_PRODUCT, 10, 4));
    }
}
