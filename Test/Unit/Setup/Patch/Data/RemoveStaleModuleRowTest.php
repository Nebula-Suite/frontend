<?php

declare(strict_types=1);

namespace Nebula\ProductLabelStorefront\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\ProductLabelStorefront\Setup\Patch\Data\RemoveStaleModuleRow;
use PHPUnit\Framework\TestCase;

class RemoveStaleModuleRowTest extends TestCase
{
    public function testDeletesOnlyTheOldModuleRow(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('delete')
            ->with('prefix_setup_module', ['module = ?' => 'Nebula_ProductLabelNft']);

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnCallback(static fn (string $t): string => 'prefix_' . $t);

        $this->assertInstanceOf(RemoveStaleModuleRow::class, (new RemoveStaleModuleRow($setup))->apply());
    }

    public function testHasNoDependenciesOrAliases(): void
    {
        $this->assertSame([], RemoveStaleModuleRow::getDependencies());
        $this->assertSame([], (new RemoveStaleModuleRow($this->createStub(ModuleDataSetupInterface::class)))->getAliases());
    }
}
