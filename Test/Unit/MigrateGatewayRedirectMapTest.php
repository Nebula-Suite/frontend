<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Checkout\Setup\Patch\Data\MigrateGatewayRedirectMap;
use PHPUnit\Framework\TestCase;

final class MigrateGatewayRedirectMapTest extends TestCase
{
    /**
     * The patch is not sequenced after the storefront rename, so every spelling a shop can still hold must match.
     */
    public function testOldPathsCoverEveryLegacySpelling(): void
    {
        self::assertEqualsCanonicalizing(
            [
                'siteation_nft/checkout/gateway_redirect_map',
                'nebula_nft/checkout/gateway_redirect_map',
                'nebula_storefront/checkout/gateway_redirect_map',
            ],
            MigrateGatewayRedirectMap::OLD_PATHS
        );
    }

    /**
     * @param list<array<string, mixed>> $table
     * @return array<string, string>
     */
    private function migrate(array $table): array
    {
        $key = static fn (array $row): string => $row['scope'] . '|' . $row['scope_id'] . '|' . $row['path'];
        $stored = [];
        foreach ($table as $row) {
            $stored[$key($row)] = $row;
        }
        $isOld = static fn (array $row): bool => in_array($row['path'], MigrateGatewayRedirectMap::OLD_PATHS, true);

        $connection = $this->createStub(AdapterInterface::class);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(
            static fn () => array_values(array_filter($stored, $isOld))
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
            static function () use (&$stored, $isOld): int {
                $stored = array_filter($stored, static fn (array $row): bool => !$isOld($row));
                return 1;
            }
        );

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MigrateGatewayRedirectMap($setup))->apply();

        return array_column($stored, 'value', 'path');
    }

    private function row(string $path, string $value): array
    {
        return ['scope' => 'default', 'scope_id' => 0, 'path' => $path, 'value' => $value];
    }

    public function testNewestLegacySpellingWinsAtOneScope(): void
    {
        $values = $this->migrate([
            $this->row('nebula_nft/checkout/gateway_redirect_map', 'nft'),
            $this->row('siteation_nft/checkout/gateway_redirect_map', 'siteation'),
            $this->row('nebula_storefront/checkout/gateway_redirect_map', 'storefront'),
        ]);

        $this->assertSame(['nebula_checkout/payment/gateway_redirect_map' => 'storefront'], $values);
    }

    public function testNebulaStorefrontBeatsSiteationNftWhateverTheRowOrder(): void
    {
        foreach ([['siteation', 'nft'], ['nft', 'siteation']] as $order) {
            $rows = array_map(
                fn (string $w): array => $w === 'nft'
                    ? $this->row('nebula_nft/checkout/gateway_redirect_map', 'nft')
                    : $this->row('siteation_nft/checkout/gateway_redirect_map', 'siteation'),
                $order
            );

            $this->assertSame(
                ['nebula_checkout/payment/gateway_redirect_map' => 'nft'],
                $this->migrate($rows)
            );
        }
    }

    public function testValueAlreadyUnderTheNewPathWins(): void
    {
        $values = $this->migrate([
            $this->row('nebula_nft/checkout/gateway_redirect_map', 'nft'),
            $this->row('nebula_checkout/payment/gateway_redirect_map', 'current'),
        ]);

        $this->assertSame(['nebula_checkout/payment/gateway_redirect_map' => 'current'], $values);
    }
}
