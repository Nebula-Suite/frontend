<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Checkout\Api\V1\CheckoutRedirectResolverInterface;
use Nebula\Checkout\Model\Checkout\MollieRedirectResolver;
use Nebula\Checkout\Model\Config;
use Nebula\Checkout\Model\Config\Source\MarketingStyle as MarketingStyleSource;
use Nebula\Checkout\Model\Config\Source\Skin as SkinSource;
use Nebula\Checkout\Model\MarketingStylePool;
use Nebula\Checkout\Model\SkinPool;
use Nebula\Checkout\Model\Timeline\StepPool;
use Nebula\Checkout\Observer\FocusedCheckoutShell;
use Nebula\Checkout\Plugin\DisableKnockoutCheckout;

require_once __DIR__ . '/_files/optional-third-party.php';

/**
 * The seams that decide whether this checkout replaces the native one, and the registries a store
 * configures it through.
 *
 * The `active` flag is a per-store rollout switch, and the two things that act on it fail in
 * opposite directions. Leave Magento's Knockout checkout rendering while this one is on and the
 * shopper gets two checkouts on one page; blank it while this one is off and the store has no
 * checkout at all. There is one plugin, one boolean, and no other guard.
 *
 * The three registries — skins, marketing styles, timeline steps — are `di.xml` arrays read as
 * arrays. Nothing type-checks an entry and nothing compares the declarations to the code that reads
 * them, so a renamed key is a skin that silently stops loading its CSS and a timeline that silently
 * stops advancing. The structural tests here read the shipped `di.xml` and hold the two halves
 * together.
 *
 * `MollieRedirectResolver` is the package's one optional-dependency seam. This module must install
 * and run on a store with no Mollie, so the contract is resolved lazily behind `interface_exists`
 * and the resolver simply declines — and "declines" has to be distinguishable from "answered
 * nothing", because the caller falls through to the next mechanism either way.
 */
class CheckoutSeamsTest extends TestCase
{
    private const DI_XML = __DIR__ . '/../../etc/di.xml';

    protected function setUp(): void
    {
        // The resolver pulls the Mollie contract from the object manager rather than taking it in
        // its constructor, which is the whole point of the seam — so the test has to provide one.
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static fn (string $type): object => new MollieTokenRepositoryFake()
        );
        ObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        MollieTokenRepositoryFake::$byOrder = null;
        // Not null — the framework refuses that. A neutral instance, so nothing later in the run
        // inherits this file's fake and resolves a Mollie repository by accident.
        ObjectManager::setInstance($this->createStub(ObjectManagerInterface::class));
    }

    // ── the rollout switch ─────────────────────────────────────────────────────────────────────

    /**
     * The whole plugin. `true` blanks Magento's Knockout checkout so it cannot render beside this
     * one; `false` lets it render, which is the fallback a store falls back TO.
     */
    #[DataProvider('rolloutProvider')]
    public function testTheStockCheckoutRendersOnlyWhileTheNativeOneIsOff(bool $active, string $expected): void
    {
        $plugin = new DisableKnockoutCheckout($this->config([Config::XML_PATH_ACTIVE => $active]));

        $result = $plugin->aroundToHtml(
            $this->createStub(\Magento\Checkout\Block\Onepage::class),
            static fn (): string => '<div id="checkout">the stock checkout</div>'
        );

        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function rolloutProvider(): array
    {
        return [
            'the native checkout is on' => [true, ''],
            'the native checkout is off' => [false, '<div id="checkout">the stock checkout</div>'],
        ];
    }

    /**
     * Blanked WITHOUT rendering it first. The stock block builds its whole jsLayout to produce HTML
     * that is about to be thrown away, on a page that is not using it.
     */
    public function testTheStockCheckoutIsNotRenderedJustToBeDiscarded(): void
    {
        $rendered = false;
        $plugin = new DisableKnockoutCheckout($this->config([Config::XML_PATH_ACTIVE => true]));

        $plugin->aroundToHtml(
            $this->createStub(\Magento\Checkout\Block\Onepage::class),
            static function () use (&$rendered): string {
                $rendered = true;

                return 'expensive';
            }
        );

        $this->assertFalse($rendered);
    }

    // ── the focused shell ──────────────────────────────────────────────────────────────────────

    /**
     * The site chrome is removed on the checkout page because the header and footer host components
     * whose Alpine bindings are not registered there — rendering them throws a wall of CSP
     * "Undefined variable" errors rather than merely looking wrong.
     */
    public function testTheSiteChromeIsStrippedOnTheCheckoutPage(): void
    {
        $stripped = $this->strip(['checkout_index_index']);

        $this->assertSame(['header.container', 'footer-container', 'page.top'], $stripped);
    }

    /** And nowhere else. The observer is global, so the handle check is the whole scoping. */
    #[DataProvider('otherPageProvider')]
    public function testNothingIsStrippedOnAnyOtherPage(array $handles): void
    {
        $this->assertSame([], $this->strip($handles));
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function otherPageProvider(): array
    {
        return [
            'the cart' => [['default', 'checkout_cart_index']],
            'the success page' => [['default', 'checkout_onepage_success']],
            'a category' => [['default', 'catalog_category_view']],
            'no handles at all' => [[]],
        ];
    }

    /** A layout-less event is a no-op rather than a fatal on a page being generated. */
    public function testAnEventWithNoLayoutIsIgnored(): void
    {
        $observer = new Observer(['event' => new \Magento\Framework\Event(['layout' => null])]);

        $this->expectNotToPerformAssertions();
        (new FocusedCheckoutShell())->execute($observer);
    }

    // ── the registries ─────────────────────────────────────────────────────────────────────────

    public function testASkinIsFoundByItsCode(): void
    {
        $pool = new SkinPool(['fylgja' => ['label' => 'Fylgja', 'css' => 'Nebula_Checkout::css/checkout.fylgja.css']]);

        $this->assertTrue($pool->has('fylgja'));
        $this->assertSame('Nebula_Checkout::css/checkout.fylgja.css', $pool->get('fylgja')['css']);
    }

    /**
     * An unknown code answers null rather than an empty entry, so the caller can tell "the store is
     * configured for a skin whose module was uninstalled" from "a skin with no CSS".
     */
    #[DataProvider('registryProvider')]
    public function testAnUnregisteredCodeIsAbsentRatherThanEmpty(string $class): void
    {
        $pool = new $class([]);

        $this->assertFalse($pool->has('gone'));
        $this->assertNull($pool->get('gone'));
    }

    /**
     * And an entry with nothing in it is still registered. `di.xml` merging produces exactly that —
     * `<item name="x" xsi:type="array"/>` — for a skin that carries no CSS and takes its label from
     * a later merge, and answering "not registered" for it would drop a store's configured skin.
     */
    #[DataProvider('registryProvider')]
    public function testAnEntryWithNothingInItIsStillRegistered(string $class): void
    {
        $pool = new $class(['bare' => []]);

        $this->assertTrue($pool->has('bare'));
        $this->assertSame([], $pool->get('bare'));
    }

    /** An entry with no label is listed under its own code, so it is still selectable. */
    #[DataProvider('registryProvider')]
    public function testAnEntryWithNoLabelIsListedUnderItsCode(string $class): void
    {
        $pool = new $class(['shopify' => ['css' => 'x'], 'named' => ['label' => 'Named']]);

        $this->assertSame(['shopify' => 'shopify', 'named' => 'Named'], $pool->getLabels());
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function registryProvider(): array
    {
        return [
            'skins' => [SkinPool::class],
            'marketing styles' => [MarketingStylePool::class],
        ];
    }

    /** The dropdown lists whatever is registered, so installing an add-on is the whole install. */
    public function testTheAdminDropdownListsEveryRegisteredSkin(): void
    {
        $source = new SkinSource(new SkinPool(['default' => ['label' => 'Default'], 'fylgja' => ['label' => 'Fylgja']]));

        $this->assertSame(
            [['value' => 'default', 'label' => 'Default'], ['value' => 'fylgja', 'label' => 'Fylgja']],
            array_map(
                static fn (array $o): array => ['value' => $o['value'], 'label' => (string) $o['label']],
                $source->toOptionArray()
            )
        );
    }

    public function testTheMarketingDropdownListsEveryRegisteredStyle(): void
    {
        $source = new MarketingStyleSource(new MarketingStylePool(['minimal' => ['label' => 'Minimal']]));

        $this->assertSame(['minimal'], array_column($source->toOptionArray(), 'value'));
    }

    // ── the timeline ───────────────────────────────────────────────────────────────────────────

    public function testTimelineStepsComeBackInTheirConfiguredOrder(): void
    {
        $pool = new StepPool([
            'delivered' => ['label' => 'Delivered', 'sort_order' => 40],
            'placed' => ['label' => 'Order placed', 'sort_order' => 10],
            'shipped' => ['label' => 'Shipped', 'sort_order' => 30],
        ]);

        $this->assertSame(['placed', 'shipped', 'delivered'], array_keys($pool->getSteps()));
    }

    /**
     * A step with no sort order sorts as zero rather than being dropped — an extension that adds one
     * and forgets the key should appear at the front of the timeline, not vanish from it.
     */
    public function testAStepWithNoSortOrderIsStillInTheTimeline(): void
    {
        $pool = new StepPool(['late' => ['sort_order' => 50], 'unsorted' => ['label' => 'Unsorted']]);

        $this->assertSame(['unsorted', 'late'], array_keys($pool->getSteps()));
    }

    /**
     * `di.xml` merging is by key, so an extension that overrides a step with a scalar — the usual
     * way of trying to remove one — leaves something that is not an entry. Dropping it is what stops
     * the timeline renderer being handed a string where it expects an array.
     */
    public function testAnEntryThatIsNotAStepIsDropped(): void
    {
        $pool = new StepPool(['placed' => ['sort_order' => 10], 'broken' => 'removed-by-an-extension']);

        $this->assertSame(['placed'], array_keys($pool->getSteps()));
    }

    /** Ties keep the order they were declared in, so a merge does not reshuffle the timeline. */
    public function testStepsWithTheSameOrderKeepTheOrderTheyWereDeclaredIn(): void
    {
        $pool = new StepPool([
            'a' => ['sort_order' => 20],
            'b' => ['sort_order' => 20],
            'c' => ['sort_order' => 20],
        ]);

        $this->assertSame(['a', 'b', 'c'], array_keys($pool->getSteps()));
    }

    // ── the shipped registries, against the file that declares them ────────────────────────────

    /**
     * `di.xml` writes these entries and the pools read them, and nothing compares the two. A renamed
     * key is a skin that silently stops loading its stylesheet and a timeline step that silently
     * stops advancing — both of which render a page that looks finished.
     */
    public function testTheShippedSkinsAreTheOnesTheConfigDefaultCanName(): void
    {
        $skins = $this->diArgument('Nebula\Checkout\Model\SkinPool', 'skins');

        $this->assertArrayHasKey(Config::DEFAULT_SKIN, $skins, 'The configured default must be a registered skin.');
        $this->assertSame(['default', 'fylgja'], array_keys($skins));
        $this->assertSame([], array_keys($skins['default']['css'] ?? []), 'The base skin loads no extra CSS.');
    }

    public function testTheShippedMarketingStylesContainTheConfiguredDefault(): void
    {
        $styles = $this->diArgument('Nebula\Checkout\Model\MarketingStylePool', 'styles');

        $this->assertArrayHasKey(Config::DEFAULT_MARKETING_STYLE, $styles);
    }

    /** Every shipped step is labelled, because an unlabelled marker says nothing at all. */
    public function testEveryShippedTimelineStepIsLabelled(): void
    {
        $steps = $this->diArgument('Nebula\Checkout\Model\Timeline\StepPool', 'steps');

        $this->assertNotEmpty($steps);
        foreach ($steps as $code => $step) {
            $this->assertArrayHasKey('label', $step, $code . ' has no label');
        }
    }

    /**
     * And exactly one of them ships with no way to be reached: `delivered` is the extension seam,
     * left empty for a carrier module to fill with its own status.
     *
     * Worth stating rather than glossing, because on a stock store that step is a marker on the
     * timeline that can never light up — a shopper sees "Delivered" greyed out forever. That is a
     * deliberate trade (the seam is the point), and this test is what makes a SECOND unreachable
     * step fail rather than quietly joining it.
     */
    public function testDeliveredIsTheOnlyStepAStockStoreCanNeverReach(): void
    {
        $steps = $this->diArgument('Nebula\Checkout\Model\Timeline\StepPool', 'steps');

        $unreachable = array_keys(array_filter(
            $steps,
            static fn (array $step): bool => array_intersect_key(
                $step,
                array_flip(['states', 'statuses', 'has_shipment', 'always'])
            ) === []
        ));

        $this->assertSame(['delivered'], $unreachable);
    }

    // ── the optional Mollie seam ───────────────────────────────────────────────────────────────

    /**
     * The contract this package makes: it installs and runs on a store with no Mollie.
     *
     * `interface_exists` cannot be both true and false in one process, so the branch itself is not
     * reachable from a suite that declares the interface for the tests below. What IS checkable is
     * the property that makes the branch necessary and that a refactor would break — **nothing in
     * this package's constructor signatures or its manifest names Mollie**. A type-hint on a Mollie
     * class does not fail a test; it fails `setup:di:compile` on every store that does not have it.
     */
    public function testNothingInThisPackageDependsOnMollie(): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);
        $required = array_keys(($manifest['require'] ?? []) + ($manifest['require-dev'] ?? []));

        $this->assertSame(
            [],
            array_filter($required, static fn (string $p): bool => str_starts_with($p, 'mollie/')),
            'The resolver reaches Mollie by name precisely so this stays true.'
        );

        foreach ((new \ReflectionClass(MollieRedirectResolver::class))->getConstructor()->getParameters() as $parameter) {
            $this->assertStringNotContainsString(
                'Mollie',
                (string) $parameter->getType(),
                'A Mollie type-hint here breaks DI compilation on every store without Mollie.'
            );
        }
    }

    public function testTheResolverBuildsMolliesOwnRedirectFromTheOrdersToken(): void
    {
        MollieTokenRepositoryFake::$byOrder = new MollieTokenFake('tr_7RkSN1zuPE');

        $url = (new MollieRedirectResolver($this->url()))->resolve($this->createStub(OrderInterface::class));

        $this->assertSame(
            'https://shop.test/mollie/checkout/redirect?paymentToken=tr_7RkSN1zuPE',
            $url,
            'The query-string form is how Mollie\'s own controller reads it back.'
        );
    }

    /**
     * An order that was not paid through Mollie has no token, and so is not this resolver's — it
     * declines rather than building a URL to a transaction that does not exist.
     */
    #[DataProvider('noTokenProvider')]
    public function testAnOrderWithNoMollieTokenIsDeclined(?MollieTokenFake $token): void
    {
        MollieTokenRepositoryFake::$byOrder = $token;

        $this->assertNull((new MollieRedirectResolver($this->url()))->resolve($this->createStub(OrderInterface::class)));
    }

    /**
     * @return array<string, array{0: MollieTokenFake|null}>
     */
    public static function noTokenProvider(): array
    {
        return [
            'no token row at all' => [null],
            'a row with an empty token' => [new MollieTokenFake('')],
        ];
    }

    /** It is a resolver like any other, which is what lets the controller stay gateway-agnostic. */
    public function testTheResolverIsOneOfTheChainableKind(): void
    {
        $this->assertInstanceOf(
            CheckoutRedirectResolverInterface::class,
            new MollieRedirectResolver($this->url())
        );
    }

    // ── the store configuration ────────────────────────────────────────────────────────────────

    /**
     * The literal paths, not the constants. `system.xml` writes these strings, the admin form saves
     * against them, and this class reads them — three files, one string, compared by nothing. A
     * rename here is a setting that saves and is never read, which reads as a toggle that does not
     * work.
     */
    public function testTheConfigPathsAreTheOnesTheAdminFormSavesTo(): void
    {
        $this->assertSame('nebula_checkout/general/active', Config::XML_PATH_ACTIVE);
        $this->assertSame('nebula_checkout/general/skin', Config::XML_PATH_SKIN);
        $this->assertSame('nebula_checkout/general/logo', Config::XML_PATH_LOGO);
        $this->assertSame('nebula_checkout/general/show_back_link', Config::XML_PATH_SHOW_BACK_LINK);
        $this->assertSame('nebula_checkout/marketing/style', Config::XML_PATH_MARKETING_STYLE);
        $this->assertSame('nebula_checkout/success/active', Config::XML_PATH_SUCCESS_ACTIVE);
    }

    /** And every one of them is declared in the module's own system.xml. */
    #[DataProvider('flagProvider')]
    public function testEveryFlagPathIsDeclaredInTheAdminForm(string $method, string $path): void
    {
        $systemXml = (string) file_get_contents(__DIR__ . '/../../etc/adminhtml/system.xml');
        [, $group, $field] = explode('/', $path);

        $this->assertMatchesRegularExpression(
            '/<group id="' . $group . '".*<field id="' . $field . '"/s',
            $systemXml,
            $path . ' is read but never offered'
        );
    }

    #[DataProvider('flagProvider')]
    public function testAFlagIsReadFromTheStoreScope(string $method, string $path): void
    {
        $config = $this->config([$path => true]);

        $this->assertTrue($config->$method(7));
        $this->assertSame([[$path, ScopeInterface::SCOPE_STORE, 7]], $this->asked);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function flagProvider(): array
    {
        return [
            'the rollout switch' => ['isActive', Config::XML_PATH_ACTIVE],
            'the back-to-shop link' => ['isBackLinkEnabled', Config::XML_PATH_SHOW_BACK_LINK],
            'the designed success page' => ['isNativeSuccess', Config::XML_PATH_SUCCESS_ACTIVE],
        ];
    }

    /**
     * A store that has never chosen gets the shipped default rather than an empty code, because an
     * empty skin code looks up nothing in the pool and renders an unstyled checkout.
     */
    #[DataProvider('defaultedValueProvider')]
    public function testAnUnsetChoiceFallsBackToTheShippedDefault(string $method, mixed $stored, string $expected): void
    {
        $config = $this->config([Config::XML_PATH_SKIN => $stored, Config::XML_PATH_MARKETING_STYLE => $stored]);

        $this->assertSame($expected, $config->$method());
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: string}>
     */
    public static function defaultedValueProvider(): array
    {
        return [
            'a chosen skin' => ['getSkin', 'fylgja', 'fylgja'],
            'no skin chosen' => ['getSkin', null, Config::DEFAULT_SKIN],
            'a skin cleared to empty' => ['getSkin', '', Config::DEFAULT_SKIN],
            'a chosen marketing style' => ['getMarketingStyle', 'cards', 'cards'],
            'no marketing style chosen' => ['getMarketingStyle', null, Config::DEFAULT_MARKETING_STYLE],
        ];
    }

    /**
     * The logo alt falls back through two other settings before giving up. A checkout logo with no
     * alt text is the one image on the page that every screen reader announces.
     */
    #[DataProvider('logoAltProvider')]
    public function testTheLogoAltFallsBackThroughTheStoresOwnDetails(mixed $alt, mixed $storeName, string $expected): void
    {
        $config = $this->config([
            'design/header/logo_alt' => $alt,
            'general/store_information/name' => $storeName,
        ]);

        $this->assertSame($expected, $config->getLogoAlt());
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed, 2: string}>
     */
    public static function logoAltProvider(): array
    {
        return [
            'the theme logo has alt text' => ['Acme Store', 'Acme Ltd', 'Acme Store'],
            'it does not, so the store name stands in' => ['', 'Acme Ltd', 'Acme Ltd'],
            'neither is set' => [null, null, ''],
        ];
    }

    /** The raw file name, not a URL: building one is the block's job, not the config's. */
    public function testTheCheckoutLogoIsTheStoredFileNameRatherThanAUrl(): void
    {
        $config = $this->config([Config::XML_PATH_LOGO => 'checkout-logo.svg']);

        $this->assertSame('checkout-logo.svg', $config->getCheckoutLogo());
    }

    /** An unset zone is '' rather than null, so a template can compare it without a cast. */
    #[DataProvider('marketingZoneProvider')]
    public function testAMarketingZoneReadsItsOwnConfigPath(string $zone, mixed $stored, string $expected): void
    {
        $config = $this->config(['nebula_checkout/marketing/' . $zone . '_cms_block' => $stored]);

        $this->assertSame($expected, $config->getMarketingCmsBlock($zone));
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: string}>
     */
    public static function marketingZoneProvider(): array
    {
        return [
            'the banner' => ['banner', 'checkout-banner', 'checkout-banner'],
            'the aside' => ['aside', 'checkout-usps', 'checkout-usps'],
            'the footer, unset' => ['footer', null, ''],
        ];
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<array{0: string, 1: string, 2: int|null}> */
    private array $asked = [];

    /**
     * @param array<string, mixed> $values
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope = 'default', mixed $scopeCode = null) use ($values): mixed {
                $this->asked[] = [$path, $scope, $scopeCode];

                return $values[$path] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            function (string $path, string $scope = 'default', mixed $scopeCode = null) use ($values): bool {
                $this->asked[] = [$path, $scope, $scopeCode];

                return (bool) ($values[$path] ?? false);
            }
        );

        return new Config($scopeConfig);
    }

    /**
     * @param list<string> $handles
     * @return list<string> the containers the observer removed
     */
    private function strip(array $handles): array
    {
        $removed = [];

        $update = $this->createStub(ProcessorInterface::class);
        $update->method('getHandles')->willReturn($handles);

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);
        $layout->method('unsetElement')->willReturnCallback(
            static function (string $name) use (&$removed, $layout): LayoutInterface {
                $removed[] = $name;

                return $layout;
            }
        );

        (new FocusedCheckoutShell())->execute(
            new Observer(['event' => new \Magento\Framework\Event(['layout' => $layout])])
        );

        return $removed;
    }

    private function url(): UrlInterface
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static function (string $route, ?array $params = null): string {
                $query = $params['_query'] ?? [];

                return 'https://shop.test/' . $route . ($query ? '?' . http_build_query($query) : '');
            }
        );

        return $url;
    }

    /**
     * One argument of one type from the shipped `di.xml`, as the compiler would hand it to the
     * constructor.
     *
     * @return array<string, mixed>
     */
    private function diArgument(string $type, string $name): array
    {
        $xml = simplexml_load_file(self::DI_XML);
        self::assertNotFalse($xml, 'etc/di.xml did not parse');

        $nodes = $xml->xpath(sprintf('//type[@name="%s"]/arguments/argument[@name="%s"]', $type, $name));
        self::assertNotEmpty($nodes, $type . ' declares no ' . $name . ' argument');

        return $this->diValue($nodes[0]);
    }

    /**
     * @return array<string, mixed>
     */
    private function diValue(\SimpleXMLElement $node): array
    {
        $out = [];
        foreach ($node->item as $item) {
            $key = (string) $item['name'];
            $out[$key] = (string) $item['xsi:type'] === 'array' || $item->item
                ? $this->diValue($item)
                : trim((string) $item);
        }

        return $out;
    }
}
