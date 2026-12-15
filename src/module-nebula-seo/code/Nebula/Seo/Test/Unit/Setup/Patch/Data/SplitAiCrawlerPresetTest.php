<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\Setup\Patch\Data\SplitAiCrawlerPreset;
use PHPUnit\Framework\TestCase;

class SplitAiCrawlerPresetTest extends TestCase
{
    /**
     * @param list<array{scope: string, scope_id: string, value: string}> $oldRows
     */
    private function patch(array $oldRows, ?array &$inserted, ?array &$deleted): SplitAiCrawlerPreset
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($oldRows);
        $connection->method('insertArray')->willReturnCallback(
            function (string $table, array $columns, array $data, $strategy) use (&$inserted): int {
                $inserted = ['columns' => $columns, 'data' => $data, 'strategy' => $strategy];

                return count($data);
            }
        );
        $connection->method('delete')->willReturnCallback(
            function (string $table, array $where) use (&$deleted): int {
                $deleted = $where;

                return 1;
            }
        );
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        return new SplitAiCrawlerPreset($setup);
    }

    public function testOldPresetBecomesTrainingBlockedAtTheSameScopes(): void
    {
        $inserted = $deleted = null;
        $this->patch([
            ['scope' => 'default', 'scope_id' => '0', 'value' => '1'],
            ['scope' => 'websites', 'scope_id' => '2', 'value' => '0'],
        ], $inserted, $deleted)->apply();

        self::assertSame(
            [
                ['default', 0, 'nebula_sitemap_robots/robots_txt/block_ai_training', '1'],
                ['websites', 2, 'nebula_sitemap_robots/robots_txt/block_ai_training', '0'],
            ],
            $inserted['data']
        );
        self::assertSame(AdapterInterface::INSERT_IGNORE, $inserted['strategy']);
        self::assertSame(['path = ?' => 'nebula_sitemap_robots/robots_txt/block_ai_crawlers'], $deleted);
    }

    public function testNothingToMigrateTouchesNothing(): void
    {
        $inserted = $deleted = null;
        $this->patch([], $inserted, $deleted)->apply();

        self::assertNull($inserted);
        self::assertNull($deleted);
    }

    public function testNewPathIsTheOneConfigReads(): void
    {
        $scopeConfig = $this->createMock(\Magento\Framework\App\Config\ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('isSetFlag')
            ->with(SplitAiCrawlerPreset::NEW_PATH, 'website', 3)->willReturn(true);

        self::assertTrue((new Config($scopeConfig))->isAiTrainingBlocked(3));
    }
}
