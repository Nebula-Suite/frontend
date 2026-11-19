<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Setup\Patch\Data;

use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Seo\Setup\Patch\Data\RenameRobotsSourceModel;
use Nebula\Seo\SitemapRobots\Model\Attribute\Source\Robots;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RenameRobotsSourceModelTest extends TestCase
{
    /** @var EavSetup&MockObject */
    private EavSetup $eavSetup;

    /** @var RenameRobotsSourceModel */
    private RenameRobotsSourceModel $patch;

    protected function setUp(): void
    {
        $this->eavSetup = $this->createMock(EavSetup::class);
        $factory = $this->createMock(EavSetupFactory::class);
        $factory->method('create')->willReturn($this->eavSetup);
        $this->patch = new RenameRobotsSourceModel(
            $this->createMock(ModuleDataSetupInterface::class),
            $factory
        );
    }

    public function testRewritesTheOldClassOnBothEntityTypes(): void
    {
        $this->eavSetup->method('getAttribute')->willReturn(RenameRobotsSourceModel::OLD_SOURCE_MODEL);
        $updated = [];
        $this->eavSetup->expects(self::exactly(2))->method('updateAttribute')
            ->willReturnCallback(function (string $entityType, string $code, string $field, string $value) use (&$updated) {
                $updated[] = [$entityType, $code, $field, $value];
                return $this->eavSetup;
            });

        $this->patch->apply();

        self::assertSame([
            ['catalog_product', 'nebula_robots', 'source_model', Robots::class],
            ['catalog_category', 'nebula_robots', 'source_model', Robots::class],
        ], $updated);
    }

    public function testLeavesAFreshInstallAlone(): void
    {
        $this->eavSetup->method('getAttribute')->willReturn(Robots::class);
        $this->eavSetup->expects(self::never())->method('updateAttribute');

        $this->patch->apply();
    }

    public function testRewritesOnlyTheEntityTypeThatStillHasTheOldClass(): void
    {
        $this->eavSetup->method('getAttribute')->willReturnMap([
            ['catalog_product', 'nebula_robots', 'source_model', Robots::class],
            ['catalog_category', 'nebula_robots', 'source_model', RenameRobotsSourceModel::OLD_SOURCE_MODEL],
        ]);
        $this->eavSetup->expects(self::once())->method('updateAttribute')
            ->with('catalog_category', 'nebula_robots', 'source_model', Robots::class);

        $this->patch->apply();
    }
}
