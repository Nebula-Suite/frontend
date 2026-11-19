<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\SocialMeta;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page as CmsPage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use Nebula\Seo\RichSnippets\Model\GuestPrice;
use Nebula\Seo\RichSnippets\Model\LogoUrl;
use Nebula\Seo\RichSnippets\Model\Schema\ProductBuilder;
use Nebula\Seo\RichSnippets\Model\SocialMeta\PageDefaults;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use PHPUnit\Framework\TestCase;

/**
 * og:title and og:description per entity: meta field first, then the entity's own source, then the page.
 */
class PageDefaultsTest extends TestCase
{
    private const PAGE_TITLE = 'Page title';
    private const PAGE_DESCRIPTION = 'Page description';

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function product(array $data): array
    {
        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getProductUrl'])
            ->getMock();
        $product->method('getId')->willReturn(5);
        $product->method('getProductUrl')->willReturn('https://shop.test/plank.html');
        $product->setData($data + ['name' => 'Plank', 'short_description' => '<p>Short</p>']);

        return $this->defaults(product: $product)->forPage('catalog_product_view');
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function category(array $data, string $pageDescription = self::PAGE_DESCRIPTION): array
    {
        $category = $this->getMockBuilder(Category::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getUrl', 'getImageUrl'])
            ->getMock();
        $category->method('getId')->willReturn(3);
        $category->method('getUrl')->willReturn('https://shop.test/hout.html');
        $category->method('getImageUrl')->willReturn(false);
        $category->setData($data + ['description' => 'Category text']);

        return $this->defaults(category: $category, pageDescription: $pageDescription)->forPage('catalog_category_view');
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function cms(array $data, string $action = 'cms_page_view'): array
    {
        $page = $this->getMockBuilder(CmsPage::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $page->method('getId')->willReturn(2);
        $page->setData($data + ['identifier' => 'over-ons']);

        return $this->defaults(cmsPage: $page)->forPage($action);
    }

    private function defaults(
        ?Product $product = null,
        ?Category $category = null,
        ?CmsPage $cmsPage = null,
        string $pageDescription = self::PAGE_DESCRIPTION
    ): PageDefaults {
        $title = $this->createStub(Title::class);
        $title->method('getShort')->willReturn(self::PAGE_TITLE);
        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getTitle')->willReturn($title);
        $pageConfig->method('getDescription')->willReturn($pageDescription);

        $catalog = $this->createStub(CatalogHelper::class);
        $catalog->method('getProduct')->willReturn($product);
        $catalog->method('getCategory')->willReturn($category);

        $image = $this->createStub(ImageHelper::class);
        $image->method('init')->willReturnSelf();
        $image->method('getUrl')->willReturn('https://shop.test/plank.jpg');

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://shop.test/over-ons');

        $config = $this->createStub(Config::class);
        $config->method('getDescriptionAttribute')->willReturn('short_description');

        $productBuilder = $this->createStub(ProductBuilder::class);
        $productBuilder->method('offerAllowed')->willReturn(false);

        $identity = $this->createStub(StoreIdentity::class);
        $identity->method('getName')->willReturn('Shop');
        $identity->method('getBaseUrl')->willReturn('https://shop.test/');

        return new PageDefaults(
            $pageConfig,
            $catalog,
            $image,
            $cmsPage ?? $this->createStub(CmsPage::class),
            $url,
            $this->createStub(ScopeConfigInterface::class),
            $identity,
            $this->createStub(LogoUrl::class),
            $config,
            $productBuilder,
            $this->createStub(GuestPrice::class),
            $this->createStub(DisplayPrice::class),
            $this->createStub(StoreManagerInterface::class)
        );
    }

    public function testProductPrefersMetaFields(): void
    {
        $tags = $this->product(['meta_title' => 'Plank | Buy', 'meta_description' => '<b>Meta</b> text']);

        self::assertSame('Plank | Buy', $tags['og:title']);
        self::assertSame('Meta text', $tags['og:description']);
    }

    public function testProductWithoutMetaFieldsUsesNameAndDescriptionAttribute(): void
    {
        $tags = $this->product(['meta_title' => ' ', 'meta_description' => null]);

        self::assertSame('Plank', $tags['og:title']);
        self::assertSame('Short', $tags['og:description']);
    }

    public function testCategoryPrefersMetaFields(): void
    {
        $tags = $this->category(['meta_title' => 'Hout kopen', 'meta_description' => 'Hout meta']);

        self::assertSame('Hout kopen', $tags['og:title']);
        self::assertSame('Hout meta', $tags['og:description']);
    }

    public function testCategoryWithoutMetaFieldsUsesThePageThenTheCategoryDescription(): void
    {
        $tags = $this->category([]);
        self::assertSame(self::PAGE_TITLE, $tags['og:title']);
        self::assertSame(self::PAGE_DESCRIPTION, $tags['og:description']);

        self::assertSame('Category text', $this->category([], '')['og:description']);
    }

    public function testCmsPagePrefersMetaFields(): void
    {
        $tags = $this->cms(['meta_title' => 'Over ons | Shop', 'meta_description' => 'Wie wij zijn']);

        self::assertSame('Over ons | Shop', $tags['og:title']);
        self::assertSame('Wie wij zijn', $tags['og:description']);
    }

    public function testCmsPageWithoutMetaFieldsUsesThePage(): void
    {
        $tags = $this->cms(['meta_title' => '', 'meta_description' => '']);

        self::assertSame(self::PAGE_TITLE, $tags['og:title']);
        self::assertSame(self::PAGE_DESCRIPTION, $tags['og:description']);
    }

    public function testHomePageIsACmsPage(): void
    {
        $tags = $this->cms(['meta_title' => 'Home meta'], 'cms_index_index');

        self::assertSame('Home meta', $tags['og:title']);
        self::assertSame(self::PAGE_DESCRIPTION, $tags['og:description']);
    }
}
