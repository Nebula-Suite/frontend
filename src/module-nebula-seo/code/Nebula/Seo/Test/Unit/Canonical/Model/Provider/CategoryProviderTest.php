<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Model\Provider;

use Magento\Catalog\Model\Category;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Registry;
use Nebula\Seo\Canonical\Model\Provider\CategoryProvider;
use PHPUnit\Framework\TestCase;

class CategoryProviderTest extends TestCase
{
    private function url(string $categoryUrl, string $action, mixed $page): ?string
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(7);
        $category->method('getUrl')->willReturn($categoryUrl);

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('getParam')->willReturnCallback(static fn (string $key) => $key === 'p' ? $page : null);

        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn($category);

        return (new CategoryProvider($request, $registry))->getCandidate()?->url;
    }

    public function testPageOneIsTheBareCategoryUrl(): void
    {
        $this->assertSame('https://shop.test/shoes.html', $this->url('https://shop.test/shoes.html', 'catalog_category_view', null));
        $this->assertSame('https://shop.test/shoes.html', $this->url('https://shop.test/shoes.html', 'catalog_category_view', '1'));
    }

    public function testPageTwoPointsToPageTwo(): void
    {
        $this->assertSame('https://shop.test/shoes.html?p=2', $this->url('https://shop.test/shoes.html', 'catalog_category_view', '2'));
    }

    public function testOtherPagesAreLeftToTheirProviders(): void
    {
        $this->assertNull($this->url('https://shop.test/shoes.html', 'catalog_product_view', null));
    }
}
