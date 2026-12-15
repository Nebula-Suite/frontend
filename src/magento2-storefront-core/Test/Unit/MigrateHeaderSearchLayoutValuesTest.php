<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\StorefrontCore\Setup\Patch\Data\MigrateConfigSectionToNebula;
use Nebula\StorefrontCore\Setup\Patch\Data\MigrateNftNames;
use Nebula\StorefrontCore\Setup\Patch\Data\MigrateHeaderSearchLayoutValues;
use PHPUnit\Framework\TestCase;

/**
 * A stored layout the source no longer offers (the retired takeover) lands on the compact
 * sheet, so the admin select and the storefront agree.
 */
final class MigrateHeaderSearchLayoutValuesTest extends TestCase
{
    public function testRewritesEveryValueOutsideTheTwoLayoutsOntoTheSheet(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'core_config_data',
                ['value' => 'sheet'],
                [
                    'path = ?' => 'nebula_storefront/components/header_search_layout',
                    'value NOT IN (?)' => ['sheet', 'panel'],
                ]
            )
            ->willReturn(1);

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MigrateHeaderSearchLayoutValues($setup))->apply();
    }

    public function testRunsAfterTheStorefrontAndSectionRenames(): void
    {
        $this->assertSame(
            [MigrateNftNames::class, MigrateConfigSectionToNebula::class],
            MigrateHeaderSearchLayoutValues::getDependencies()
        );
    }
}
