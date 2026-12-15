<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Checkout\Setup\Patch\Data\MigrateConfigSectionToNebula;
use PHPUnit\Framework\TestCase;

/**
 * A value already stored under the new section wins over the old one at the same scope.
 */
final class MigrateConfigSectionToNebulaTest extends TestCase
{
    /**
     * Run the patch against an in-memory core_config_data keyed like the real table.
     *
     * The upsert follows MySQL: a duplicate key updates only the columns the caller
     * lists, and an empty list means every column.
     *
     * @param list<array<string, mixed>> $table
     * @return array<string, array<string, mixed>>
     */
    private function migrate(array $table): array
    {
        $key = static fn (array $row): string => $row['scope'] . '|' . $row['scope_id'] . '|' . $row['path'];
        $stored = [];
        foreach ($table as $row) {
            $stored[$key($row)] = $row;
        }

        $connection = $this->createStub(AdapterInterface::class);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(
            static fn () => array_values(array_filter(
                $stored,
                static fn (array $row): bool => str_starts_with($row['path'], 'siteation_checkout/')
            ))
        );
        $connection->method('insertOnDuplicate')->willReturnCallback(
            static function ($t, array $data, array $update) use (&$stored, $key): int {
                $k = $key($data);
                if (!isset($stored[$k])) {
                    $stored[$k] = $data;
                    return 1;
                }
                foreach ($update === [] ? array_keys($data) : $update as $column => $source) {
                    $keepsStored = $source instanceof Expression && (string) $source === '`' . $column . '`';
                    if (!$keepsStored) {
                        $stored[$k][is_int($column) ? $source : $column] = $data[is_int($column) ? $source : $column];
                    }
                }
                return 2;
            }
        );
        $connection->method('quoteInto')->willReturnArgument(0);
        $connection->method('delete')->willReturnCallback(
            static function () use (&$stored): int {
                $stored = array_filter(
                    $stored,
                    static fn (array $row): bool => !str_starts_with($row['path'], 'siteation_checkout/')
                );
                return 1;
            }
        );

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MigrateConfigSectionToNebula($setup))->apply();

        return array_column($stored, 'value', 'path');
    }

    public function testExistingNewPathValueWinsAtTheSameScope(): void
    {
        $values = $this->migrate([
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'siteation_checkout/general/enabled', 'value' => '0'],
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'nebula_checkout/general/enabled', 'value' => '1'],
        ]);

        $this->assertSame(['nebula_checkout/general/enabled' => '1'], $values);
    }

    public function testOldValueMovesWhenNothingIsStoredUnderTheNewPath(): void
    {
        $values = $this->migrate([
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'siteation_checkout/general/enabled', 'value' => '0'],
        ]);

        $this->assertSame(['nebula_checkout/general/enabled' => '0'], $values);
    }
}
