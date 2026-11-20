<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Builder;
use Magento\Backend\Model\Menu\Builder\AbstractCommand;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\CookieConsent\Plugin\MenuParent;
use PHPUnit\Framework\TestCase;

class MenuParentTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testMenuXmlNeverNamesNebulaMenu(): void
    {
        $xml = (string) file_get_contents(self::ROOT . '/etc/adminhtml/menu.xml');
        $menu = simplexml_load_string($xml);
        self::assertNotFalse($menu);
        self::assertSame([], $menu->xpath('//add[@parent="Nebula_Menu::stores_settings"]'));
        self::assertSame([], $menu->xpath('//add[@dependsOnModule="Nebula_Menu"]'));
    }

    public function testEntriesMoveUnderNebulaMenuWhileItIsPresent(): void
    {
        $moved = [];
        $builder = $this->createMock(Builder::class);
        $builder->expects(self::exactly(2))->method('processCommand')
            ->willReturnCallback(function (AbstractCommand $command) use (&$moved, $builder): Builder {
                $moved[$command->getId()] = $command->execute()['parent'];

                return $builder;
            });

        $this->plugin(['Nebula_Menu'])->beforeGetResult($builder, $this->createStub(Menu::class));

        self::assertSame(['a' => 'Nebula_Menu::stores_settings', 'b' => 'Nebula_Menu::stores_settings'], $moved);
    }

    public function testNothingChangesWithoutNebulaMenu(): void
    {
        $builder = $this->createMock(Builder::class);
        $builder->expects(self::never())->method('processCommand');

        $this->plugin([])->beforeGetResult($builder, $this->createStub(Menu::class));
    }

    /**
     * @param string[] $present
     * @return MenuParent
     */
    private function plugin(array $present): MenuParent
    {
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('has')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));

        return new MenuParent($list, ['a', 'b']);
    }
}
