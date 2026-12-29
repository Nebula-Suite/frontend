<?php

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
use Magento\Store\Model\Store;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\LogoUrl;
use Nebula\Seo\RichSnippets\Model\ProductFacts;
use Nebula\Seo\RichSnippets\Model\Schema\ProductBuilder;
use Nebula\Seo\RichSnippets\Model\SocialMeta\ListingImage;
use Nebula\Seo\RichSnippets\Model\SocialMeta\PageDefaults;
use Nebula\Seo\RichSnippets\Model\SocialMeta\Tags;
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
    private function category(
        array $data,
        string $pageDescription = self::PAGE_DESCRIPTION,
        string|false $imageUrl = false,
        string $listingImage = '',
        string $logo = ''
    ): array {
        $category = $this->getMockBuilder(Category::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getUrl', 'getImageUrl'])
            ->getMock();
        $category->method('getId')->willReturn(3);
        $category->method('getUrl')->willReturn('https://shop.test/hout.html');
        $category->method('getImageUrl')->willReturn($imageUrl);
        $category->setData($data + ['description' => 'Category text']);

        return $this->defaults(
            category: $category,
            pageDescription: $pageDescription,
            listingImage: $listingImage,
            logo: $logo
        )->forPage('catalog_category_view');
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
        string $pageDescription = self::PAGE_DESCRIPTION,
        string $listingImage = '',
        string $logo = '',
        ?ProductFacts $facts = null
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
        $productBuilder->method('offerAllowed')->willReturn($facts !== null);

        $identity = $this->createStub(StoreIdentity::class);
        $identity->method('getName')->willReturn('Shop');
        $identity->method('getBaseUrl')->willReturn('https://shop.test/');

        $logoUrl = $this->createStub(LogoUrl::class);
        $logoUrl->method('get')->willReturn($logo);
        $listing = $this->createStub(ListingImage::class);
        $listing->method('url')->willReturn($listingImage);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->createStub(Store::class));

        return new PageDefaults(
            $pageConfig,
            $catalog,
            $image,
            $cmsPage ?? $this->createStub(CmsPage::class),
            $url,
            $this->createStub(ScopeConfigInterface::class),
            $identity,
            $logoUrl,
            $config,
            $productBuilder,
            $facts ?? $this->createStub(ProductFacts::class),
            $storeManager,
            $listing
        );
    }

    public function testProductPriceTagsAreTheOfferPrice(): void
    {
        $tags = $this->priceTags(['amount' => '12.10', 'currency' => 'EUR']);

        self::assertSame('12.10', $tags['product:price:amount']);
        self::assertSame('EUR', $tags['product:price:currency']);
    }

    public function testProductWithoutASingleOfferPriceHasNoPriceTags(): void
    {
        $tags = $this->priceTags(null);

        self::assertArrayNotHasKey('product:price:amount', $tags);
        self::assertArrayNotHasKey('product:price:currency', $tags);
    }

    /**
     * @param array{amount: string, currency: string}|null $offerPrice
     * @return array<string, string>
     */
    private function priceTags(?array $offerPrice): array
    {
        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getProductUrl'])
            ->getMock();
        $product->method('getId')->willReturn(5);
        $facts = $this->createStub(ProductFacts::class);
        $facts->method('guestPrice')->willReturn(10.0);
        $facts->method('offerPrice')->willReturn($offerPrice);

        return $this->defaults(product: $product, facts: $facts)->forPage('catalog_product_view');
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

    public function testCategoryDescriptionChainStopsAtTheFirstStepThatHasText(): void
    {
        $meta = $this->category(['meta_description' => 'Hout meta', 'description' => '<p>Own text</p>']);
        self::assertSame('Hout meta', $meta['og:description']);

        $own = $this->category(['meta_description' => ' ', 'description' => '<p>Own <b>text</b></p>']);
        self::assertSame('Own text', $own['og:description']);

        $trimmed = $this->category(['description' => str_repeat('word ', 80)]);
        self::assertLessThanOrEqual(Tags::DESCRIPTION_LENGTH, mb_strlen($trimmed['og:description']));
        self::assertStringStartsWith('word word', $trimmed['og:description']);
    }

    public function testCategoryWithoutMetaOrDescriptionLeavesTheStoreDefaultToTheCaller(): void
    {
        $tags = $this->category(['description' => '<p> </p>']);

        self::assertSame(self::PAGE_DESCRIPTION, $tags['og:description']);
    }

    public function testCategoryImageChainStopsAtTheFirstStepThatHasAnImage(): void
    {
        $own = $this->category([], imageUrl: 'https://shop.test/own.jpg', listingImage: 'https://shop.test/p.jpg', logo: 'https://shop.test/logo.png');
        self::assertSame('https://shop.test/own.jpg', $own['og:image']);

        $product = $this->category([], listingImage: 'https://shop.test/p.jpg', logo: 'https://shop.test/logo.png');
        self::assertSame('https://shop.test/p.jpg', $product['og:image']);

        $emptyOwn = $this->category([], imageUrl: '', listingImage: 'https://shop.test/p.jpg');
        self::assertSame('https://shop.test/p.jpg', $emptyOwn['og:image']);

        $logo = $this->category([], logo: 'https://shop.test/logo.png');
        self::assertSame('https://shop.test/logo.png', $logo['og:image']);

        self::assertArrayNotHasKey('og:image', $this->category([], logo: 'https://shop.test/logo.svg'));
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
