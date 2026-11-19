<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\SocialMeta;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page as CmsPage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\DisplayPrice;
use Nebula\Seo\RichSnippets\Model\GuestPrice;
use Nebula\Seo\RichSnippets\Model\LogoUrl;
use Nebula\Seo\RichSnippets\Model\Schema\ProductBuilder;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;

/**
 * The og:* values a page would carry on its own. Title and description prefer the entity's meta title
 * and meta description (what the shop owner wrote for search results), then the entity's own source
 * (product name and description attribute, category description), then the page's <title> and meta
 * description. Plus the entity's URL and image; a category without an image takes its first listed
 * product's image, then the store logo. A product also gets product:price:amount and
 * product:price:currency, from the guest price index only (Model\GuestPrice): a B2B price must never reach
 * cached HTML. No tags when the offer mode hides the Offer, so they follow the JSON-LD Offer.
 */
class PageDefaults
{
    public const PAGES = ['cms_index_index', 'cms_page_view', 'catalog_category_view', 'catalog_product_view'];

    /** Image types Facebook, LinkedIn and X render in a card; an SVG logo is no share image. */
    private const RASTER = '/\.(jpe?g|png|webp|gif)(\?.*)?$/i';

    public function __construct(
        private readonly PageConfig $pageConfig,
        private readonly CatalogHelper $catalogHelper,
        private readonly ImageHelper $imageHelper,
        private readonly CmsPage $cmsPage,
        private readonly UrlInterface $urlBuilder,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreIdentity $storeIdentity,
        private readonly LogoUrl $logoUrl,
        private readonly Config $config,
        private readonly ProductBuilder $productBuilder,
        private readonly GuestPrice $guestPrice,
        private readonly DisplayPrice $displayPrice,
        private readonly StoreManagerInterface $storeManager,
        private readonly ListingImage $listingImage
    ) {
    }

    /**
     * @return array<string, string> og:* values; empty for a page this module leaves alone
     */
    public function forPage(string $fullActionName): array
    {
        $entity = match ($fullActionName) {
            'catalog_category_view' => $this->category(),
            'catalog_product_view' => $this->product(),
            'cms_index_index' => [
                'og:url' => $this->storeIdentity->getBaseUrl(),
                'og:image' => $this->logo(),
            ] + $this->cmsMeta(),
            'cms_page_view' => $this->cmsPage(),
            default => null,
        };
        if ($entity === null) {
            return [];
        }

        return $entity + [
            'og:type' => 'website',
            'og:title' => Tags::plain((string) $this->pageConfig->getTitle()->getShort(), 120),
            'og:description' => Tags::plain((string) $this->pageConfig->getDescription()),
            'og:site_name' => $this->storeIdentity->getName(),
            'og:locale' => (string) $this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE),
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function category(): ?array
    {
        $category = $this->catalogHelper->getCategory();
        if (!$category instanceof Category || !$category->getId()) {
            return null;
        }
        $image = $category->getImageUrl();
        if (!is_string($image) || $image === '') {
            $image = $this->listingImage->url();
        }

        return array_filter([
            'og:url' => (string) $category->getUrl(),
            'og:image' => $image !== '' ? $image : $this->logo(),
            'og:title' => Tags::first(120, $category->getData('meta_title')),
            'og:description' => Tags::first(
                Tags::DESCRIPTION_LENGTH,
                $category->getData('meta_description'),
                $category->getDescription()
            ),
        ]);
    }

    /**
     * @return array<string, string>|null
     */
    private function product(): ?array
    {
        $product = $this->catalogHelper->getProduct();
        if (!$product instanceof Product || !$product->getId()) {
            return null;
        }
        $attribute = $this->config->getDescriptionAttribute() ?? 'short_description';

        return array_filter([
            'og:type' => 'product',
            'og:title' => Tags::first(120, $product->getData('meta_title'), $product->getName()),
            'og:url' => (string) $product->getProductUrl(),
            'og:image' => (string) $this->imageHelper->init($product, 'product_base_image')->getUrl(),
            'og:description' => Tags::first(
                Tags::DESCRIPTION_LENGTH,
                $product->getData('meta_description'),
                $product->getData($attribute)
            ),
        ] + $this->price($product));
    }

    /**
     * @return array<string, string> empty when the offer mode hides prices or the product has no guest price
     */
    private function price(Product $product): array
    {
        if (!$this->productBuilder->offerAllowed()) {
            return [];
        }
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $price = $this->guestPrice->get((int) $product->getId(), (int) $store->getWebsiteId());
        if ($price === null || $price <= 0) {
            return [];
        }

        return [
            'product:price:amount' => number_format($this->displayPrice->amount($product, $price), 2, '.', ''),
            'product:price:currency' => $this->displayPrice->currency(),
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function cmsPage(): ?array
    {
        if (!$this->cmsPage->getId()) {
            return null;
        }

        return [
            'og:url' => $this->urlBuilder->getUrl(null, ['_direct' => (string) $this->cmsPage->getIdentifier()]),
            'og:image' => $this->logo(),
        ] + $this->cmsMeta();
    }

    /**
     * The CMS page's meta title and description, when set; the home page is a CMS page too.
     *
     * @return array<string, string>
     */
    private function cmsMeta(): array
    {
        if (!$this->cmsPage->getId()) {
            return [];
        }

        return array_filter([
            'og:title' => Tags::first(120, $this->cmsPage->getMetaTitle()),
            'og:description' => Tags::first(Tags::DESCRIPTION_LENGTH, $this->cmsPage->getMetaDescription()),
        ]);
    }

    private function logo(): string
    {
        $url = $this->logoUrl->get();

        return preg_match(self::RASTER, $url) === 1 ? $url : '';
    }
}
