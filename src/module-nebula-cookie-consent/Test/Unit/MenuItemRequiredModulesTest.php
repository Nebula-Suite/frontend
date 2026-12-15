<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Backend\Model\Menu\Item;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\CookieConsent\Plugin\MenuItemRequiredModules;
use PHPUnit\Framework\TestCase;

class MenuItemRequiredModulesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /**
     * @param string[] $present
     * @return MenuItemRequiredModules
     */
    private function plugin(array $present): MenuItemRequiredModules
    {
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('has')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));

        return new MenuItemRequiredModules($list, ['entry' => ['Nebula_Grid']]);
    }

    private function item(string $id): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn($id);

        return $item;
    }

    public function testEntryHidesWhenItsScreenModuleIsMissing(): void
    {
        self::assertTrue($this->plugin([])->afterIsDisabled($this->item('entry'), false));
    }

    public function testEntryShowsWhenItsScreenModuleIsPresent(): void
    {
        self::assertFalse($this->plugin(['Nebula_Grid'])->afterIsDisabled($this->item('entry'), false));
    }

    public function testMagentoVerdictAndOtherItemsAreLeftAlone(): void
    {
        self::assertTrue($this->plugin(['Nebula_Grid'])->afterIsDisabled($this->item('entry'), true));
        self::assertFalse($this->plugin([])->afterIsDisabled($this->item('other'), false));
    }

    public function testDiNamesTheScreenModuleOfEveryStoresEntry(): void
    {
        $di = simplexml_load_file(self::ROOT . '/etc/adminhtml/di.xml');
        self::assertNotFalse($di);
        $expected = [
            'Nebula_CookieConsent::banner_texts' => 'Nebula_Form',
            'Nebula_CookieConsent::cookie_list' => 'Nebula_Form',
            'Nebula_CookieConsent::unknown_cookies' => 'Nebula_Grid',
        ];
        foreach ($expected as $id => $module) {
            $found = $di->xpath(sprintf('//argument[@name="requiredModules"]/item[@name="%s"]/item', $id)) ?: [];
            self::assertSame([$module], array_map('strval', $found), $id);
        }
    }
}
