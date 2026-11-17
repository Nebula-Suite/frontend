<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\Collection as CountryCollection;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Option;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Checkout\ViewModel\Directory;
use Nebula\Checkout\ViewModel\ProductImage;
use Nebula\Checkout\ViewModel\ReCaptcha;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * What the checkout templates ask for: the reCAPTCHA wiring, the line-item image, the country list
 * and the last two merchant text blocks.
 *
 * The reCAPTCHA view model is the mirror of `Model\Checkout\ReCaptchaValidator`, and the pair only
 * makes sense together. **This one fails open and that one fails closed**, deliberately: if this
 * cannot tell whether reCAPTCHA is on it renders no widget, and if the validator cannot tell it
 * still refuses the order. Get the asymmetry backwards and a store either shows a widget it cannot
 * verify, or verifies a token no widget ever minted — and the second one takes checkout down.
 *
 * `ProductImage::itemUrl()` decides which picture a shopper sees against the line they are paying
 * for. A configurable item's chosen variant wins over the parent, and each of the three conditions
 * guarding that is a real state: no option (a simple product), an option with no product (a
 * half-loaded quote item), and a variant with no image of its own — where the parent's is the right
 * answer rather than a blank.
 *
 * The USP list is a textarea parsed into rows, which makes it the same shape as the gateway redirect
 * map: merchant-typed text, one delimiter, and every malformed line a decision about whether the
 * block renders or breaks.
 */
class CheckoutViewModelsTest extends TestCase
{
    private const FORM = ReCaptcha::FORM_PLACE_ORDER;

    // ── the reCAPTCHA wiring ───────────────────────────────────────────────────────────────────

    /** No modules, no widget — and nothing is asked of the object manager to find that out. */
    public function testAnInstallWithoutReCaptchaRendersNoWidget(): void
    {
        $viewModel = $this->reCaptcha(hasModule: false);

        $this->assertFalse($viewModel->isEnabled(self::FORM));
        $this->assertNull($viewModel->getType(self::FORM));
        $this->assertSame('', $viewModel->getSiteKey(self::FORM));
        $this->assertSame([], $this->resolved);
    }

    public function testAnEnabledFormReportsItsTypeAndKey(): void
    {
        $viewModel = $this->reCaptcha(type: ReCaptcha::TYPE_V3, siteKey: '6Lc_site_key');

        $this->assertTrue($viewModel->isEnabled(self::FORM));
        $this->assertTrue($viewModel->isV3(self::FORM));
        $this->assertSame('6Lc_site_key', $viewModel->getSiteKey(self::FORM));
    }

    /**
     * v3 is the only type the no-RequireJS shim can wire, so the template gates on it. A store
     * configured for a checkbox or invisible reCAPTCHA renders nothing rather than a widget the
     * page cannot drive.
     */
    #[DataProvider('captchaTypeProvider')]
    public function testOnlyV3IsWiredUp(?string $type, bool $expected): void
    {
        $this->assertSame($expected, $this->reCaptcha(type: $type)->isV3(self::FORM));
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function captchaTypeProvider(): array
    {
        return [
            'v3' => [ReCaptcha::TYPE_V3, true],
            'invisible' => ['invisible', false],
            'the checkbox' => ['recaptcha', false],
            'none resolved' => [null, false],
        ];
    }

    /** A form that is off answers nothing for all three, without asking further. */
    public function testAFormThatIsOffIsNotAskedAboutItsTypeOrKey(): void
    {
        $viewModel = $this->reCaptcha(enabled: false);

        $this->assertNull($viewModel->getType(self::FORM));
        $this->assertSame('', $viewModel->getSiteKey(self::FORM));
        $this->assertSame(
            [IsCaptchaEnabledInterface::class, IsCaptchaEnabledInterface::class],
            $this->resolved,
            'Once per call, and never past the enabled check.'
        );
    }

    /**
     * Everything that can break here fails OPEN, which is the opposite of the validator and is the
     * point: no widget renders, and the server-side check still refuses an unverified order. A
     * failure here that instead claimed reCAPTCHA was on would render a widget with no site key.
     *
     * The enabled check is the one that suppresses everything, because both other answers are gated
     * on it.
     */
    public function testAFailedEnabledCheckSuppressesTheWholeWidget(): void
    {
        $viewModel = $this->reCaptcha(enabled: new \RuntimeException('reCAPTCHA config unavailable'));

        $this->assertFalse($viewModel->isEnabled(self::FORM));
        $this->assertFalse($viewModel->isV3(self::FORM));
        $this->assertSame('', $viewModel->getSiteKey(self::FORM));
    }

    /**
     * The other two are independent, and deliberately so — each answers for itself and neither
     * drags the other down. A type nobody can resolve is not v3, so the wiring is skipped; the site
     * key is still perfectly resolvable and saying otherwise would be inventing a second failure.
     */
    public function testAFailedTypeResolverSkipsTheWiringAndNothingElse(): void
    {
        $viewModel = $this->reCaptcha(type: new \RuntimeException('no type for that form'));

        $this->assertFalse($viewModel->isV3(self::FORM));
        $this->assertNull($viewModel->getType(self::FORM));
        $this->assertSame('6Lc_site_key', $viewModel->getSiteKey(self::FORM));
    }

    /** And a config that will not load costs the key, not the type. */
    public function testAFailedConfigResolverCostsTheKeyAndNothingElse(): void
    {
        $viewModel = $this->reCaptcha(key: new \RuntimeException('no ui config'));

        $this->assertSame('', $viewModel->getSiteKey(self::FORM));
        $this->assertTrue($viewModel->isV3(self::FORM));
    }

    /** A config with no rendering block, or none with a key in it, is an empty key not a warning. */
    #[DataProvider('missingSiteKeyProvider')]
    public function testAConfigWithNoSiteKeyInItAnswersAnEmptyOne(array $uiConfig): void
    {
        $this->assertSame('', $this->reCaptcha(uiConfig: $uiConfig)->getSiteKey(self::FORM));
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function missingSiteKeyProvider(): array
    {
        return [
            'no rendering block' => [[]],
            'a rendering block with no key' => [['rendering' => ['theme' => 'light']]],
            'an empty key' => [['rendering' => ['sitekey' => '']]],
        ];
    }

    /**
     * The literal strings, not the constants. Both are values Magento's own config stores and this
     * module only reads, so comparing a constant to itself proves nothing.
     */
    public function testTheWiredTypeIsTheOneMagentoStores(): void
    {
        $this->assertSame('recaptcha_v3', ReCaptcha::TYPE_V3);
    }

    /** The form id is the one Magento's own checkout reCAPTCHA registers. */
    public function testTheFormIdMatchesMagentosOwn(): void
    {
        $this->assertSame('place_order', ReCaptcha::FORM_PLACE_ORDER);
        $this->assertSame(
            \Nebula\Checkout\Model\Checkout\ReCaptchaValidator::FORM_ID,
            ReCaptcha::FORM_PLACE_ORDER,
            'The widget and the server-side check must be talking about the same form.'
        );
    }

    // ── the line-item image ────────────────────────────────────────────────────────────────────

    /** A simple product has no variant to prefer, so the line shows its own image. */
    public function testASimpleLineShowsItsOwnImage(): void
    {
        $url = $this->productImage()->itemUrl($this->item('parent-image.jpg'), 'cart_page_product_thumbnail');

        $this->assertSame('https://shop.test/media/parent-image.jpg', $url);
    }

    /**
     * A configurable line shows the variant the shopper chose. Falling back to the parent here is
     * the bug this preference exists to avoid: a shopper who picked the red one sees the blue one
     * on the page where they confirm the order.
     */
    public function testAConfigurableLineShowsTheVariantThatWasChosen(): void
    {
        $url = $this->productImage()->itemUrl(
            $this->item('parent-image.jpg', variantThumbnail: 'red-variant.jpg'),
            'cart_page_product_thumbnail'
        );

        $this->assertSame('https://shop.test/media/red-variant.jpg', $url);
    }

    /**
     * And the parent's image is right whenever the variant cannot supply one. Each of these is a
     * real quote-item state rather than a defensive flourish.
     *
     * @param array<string, mixed> $variant
     */
    #[DataProvider('parentImageProvider')]
    public function testTheParentImageStandsWhenTheVariantHasNone(array $variant): void
    {
        $url = $this->productImage()->itemUrl(
            $this->item('parent-image.jpg', ...$variant),
            'cart_page_product_thumbnail'
        );

        $this->assertSame('https://shop.test/media/parent-image.jpg', $url);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function parentImageProvider(): array
    {
        return [
            'no simple_product option at all' => [[]],
            'the option carries no product' => [['optionWithoutProduct' => true]],
            'the variant has no image of its own' => [['variantThumbnail' => '']],
        ];
    }

    /** The role is passed through, because it is the theme's view.xml that names it. */
    public function testTheImageRoleIsTheOneTheThemeAsksFor(): void
    {
        $this->productImage()->itemUrl($this->item('x.jpg'), 'checkout_summary_thumbnail');

        $this->assertSame(['checkout_summary_thumbnail'], $this->imageRoles);
    }

    // ── the country list ───────────────────────────────────────────────────────────────────────

    /**
     * The allowed countries for THIS store, not every country Magento knows. A store that ships to
     * two countries whose checkout offers two hundred is a form that accepts addresses it will then
     * refuse at the shipping step.
     */
    public function testTheCountryListIsTheStoresAllowedOne(): void
    {
        $options = $this->directory([['value' => 'NL', 'label' => 'Netherlands']])->getCountryOptions();

        $this->assertSame([['value' => 'NL', 'label' => 'Netherlands']], $options);
        $this->assertSame([true], $this->loadedByStore, 'Scoped to the store.');
        $this->assertSame(
            [false],
            $this->emptyOptionAsked,
            'And with no leading blank: the checkout country field is required, so an empty option '
            . 'is a selectable non-answer.'
        );
    }

    public function testTheDefaultCountryIsTheStoresOwn(): void
    {
        $this->assertSame('NL', $this->directory([], defaultCountry: 'NL')->getDefaultCountry());
    }

    /**
     * The regions the address form offers per country, from core's region data. A country the
     * store requires a region for is required even without a list (a free-text region); an
     * optional country's list is only offered when the store shows optional regions (#281).
     */
    public function testRegionsComePerCountryWithWhetherTheyAreRequired(): void
    {
        $regions = $this->directory([], regionData: [
            'config' => ['show_all_regions' => false, 'regions_required' => ['US', 'XX']],
            'US' => [12 => ['code' => 'CA', 'name' => 'California'], 33 => ['code' => 'MI', 'name' => 'Michigan']],
            'DE' => [81 => ['code' => 'BAY', 'name' => 'Bayern']],
        ])->getRegions();

        $this->assertSame([
            'US' => ['required' => true, 'regions' => [['id' => '12', 'name' => 'California'], ['id' => '33', 'name' => 'Michigan']]],
            'XX' => ['required' => true, 'regions' => []],
        ], $regions);
    }

    public function testAnOptionalCountrysListIsOfferedWhenTheStoreShowsOptionalRegions(): void
    {
        $regions = $this->directory([], regionData: [
            'config' => ['show_all_regions' => true, 'regions_required' => []],
            'DE' => [81 => ['code' => 'BAY', 'name' => 'Bayern']],
        ])->getRegions();

        $this->assertSame(['DE' => ['required' => false, 'regions' => [['id' => '81', 'name' => 'Bayern']]]], $regions);
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<string> */
    private array $resolved = [];

    /** @var list<string> */
    private array $imageRoles = [];

    /** @var list<bool> */
    private array $loadedByStore = [];

    /** @var list<bool> whether an empty leading option was requested */
    private array $emptyOptionAsked = [];

    /**
     * @param array<string, mixed> $uiConfig
     */
    private function reCaptcha(
        bool $hasModule = true,
        bool|\Throwable $enabled = true,
        string|\Throwable|null $type = ReCaptcha::TYPE_V3,
        string $siteKey = '6Lc_site_key',
        \Throwable|null $key = null,
        ?array $uiConfig = null
    ): ReCaptcha {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturn($hasModule);

        $isEnabled = $this->createStub(IsCaptchaEnabledInterface::class);
        $isEnabled->method('isCaptchaEnabledFor')->willReturnCallback(
            static function () use ($enabled): bool {
                if ($enabled instanceof \Throwable) {
                    throw $enabled;
                }

                return $enabled;
            }
        );

        $typeResolver = $this->createStub(CaptchaTypeResolverInterface::class);
        $typeResolver->method('getCaptchaTypeFor')->willReturnCallback(
            static function () use ($type): ?string {
                if ($type instanceof \Throwable) {
                    throw $type;
                }

                return $type;
            }
        );

        $uiResolver = $this->createStub(UiConfigResolverInterface::class);
        $uiResolver->method('get')->willReturnCallback(
            static function () use ($key, $uiConfig, $siteKey): array {
                if ($key !== null) {
                    throw $key;
                }

                return $uiConfig ?? ['rendering' => ['sitekey' => $siteKey]];
            }
        );

        $services = [
            IsCaptchaEnabledInterface::class => $isEnabled,
            CaptchaTypeResolverInterface::class => $typeResolver,
            UiConfigResolverInterface::class => $uiResolver,
        ];

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            function (string $requested) use ($services): object {
                $this->resolved[] = $requested;

                return $services[$requested];
            }
        );

        return new ReCaptcha($moduleList, $objectManager);
    }

    private function productImage(): ProductImage
    {
        $helper = $this->createStub(ImageHelper::class);
        $helper->method('init')->willReturnCallback(
            function (ProductInterface $product, string $imageId) use (&$helper): ImageHelper {
                $this->imageRoles[] = $imageId;
                $this->currentImage = (string) $product->getData('thumbnail');

                return $helper;
            }
        );
        $helper->method('getUrl')->willReturnCallback(
            fn (): string => 'https://shop.test/media/' . $this->currentImage
        );

        return new ProductImage($helper);
    }

    private string $currentImage = '';

    /**
     * A product with a real `getThumbnail()`. It is a DataObject magic getter, not a declared
     * method, so it cannot be configured on a double — and it is the exact call the variant
     * preference turns on.
     */
    private function product(string $thumbnail): \Magento\Catalog\Model\Product
    {
        return new class ($thumbnail) extends \Magento\Catalog\Model\Product {
            public function __construct(private string $thumbnail)
            {
            }

            public function getThumbnail()
            {
                return $this->thumbnail;
            }

            public function getData($key = '', $index = null)
            {
                return $this->thumbnail;
            }
        };
    }

    private function item(
        string $parentThumbnail,
        ?string $variantThumbnail = null,
        bool $optionWithoutProduct = false
    ): Item {
        $parent = $this->product($parentThumbnail);

        $option = null;
        if ($variantThumbnail !== null || $optionWithoutProduct) {
            $option = $this->createStub(Option::class);
            $option->method('getProduct')->willReturn(
                $optionWithoutProduct ? null : $this->product((string) $variantThumbnail)
            );
        }

        $item = $this->createStub(Item::class);
        $item->method('getProduct')->willReturn($parent);
        // Keyed on the code, so asking for a different one finds nothing — otherwise any code at
        // all would appear to resolve the variant.
        $item->method('getOptionByCode')->willReturnCallback(
            static fn (string $code): ?Option => $code === 'simple_product' ? $option : null
        );

        return $item;
    }

    /**
     * @param list<array{value: string, label: string}> $options
     * @param array<string, mixed> $regionData what core's Directory helper getRegionData() returns
     */
    private function directory(array $options, string $defaultCountry = 'GB', array $regionData = []): Directory
    {
        $collection = $this->createStub(CountryCollection::class);
        $collection->method('loadByStore')->willReturnCallback(
            function () use ($collection): CountryCollection {
                $this->loadedByStore[] = true;

                return $collection;
            }
        );
        $collection->method('toOptionArray')->willReturnCallback(
            function (bool $empty = true) use ($options): array {
                $this->emptyOptionAsked[] = $empty;

                return $options;
            }
        );

        $factory = $this->createStub(CountryCollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $helper = $this->createStub(DirectoryHelper::class);
        $helper->method('getDefaultCountry')->willReturn($defaultCountry);
        $helper->method('getRegionData')->willReturn($regionData);

        return new Directory($helper, $factory);
    }
}
