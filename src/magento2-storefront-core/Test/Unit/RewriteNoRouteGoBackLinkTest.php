<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\StorefrontCore\Setup\Patch\Data\RewriteNoRouteGoBackLink;
use PHPUnit\Framework\TestCase;

/**
 * The inline back handler the storefront CSP blocks becomes a data attribute in stored CMS
 * pages and blocks, and nothing else in the content changes.
 */
final class RewriteNoRouteGoBackLinkTest extends TestCase
{
    public function testRewritesOnlyContentHoldingTheHandlerInPagesAndBlocks(): void
    {
        $updated = [];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('quote')->willReturnCallback(static fn (string $v): string => "'" . $v . "'");
        $connection->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(function (string $table, array $bind, array $where) use (&$updated): int {
                $updated[$table] = [$bind, $where];
                return 1;
            });

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new RewriteNoRouteGoBackLink($setup))->apply();

        $this->assertSame(['cms_page', 'cms_block'], array_keys($updated));
        foreach ($updated as [$bind, $where]) {
            $this->assertInstanceOf(Expression::class, $bind['content']);
            $this->assertSame(
                "REPLACE(content, 'onclick=\"history.go(-1); return false;\"', 'data-history-back')",
                (string) $bind['content']
            );
            $this->assertSame(['content LIKE ?' => '%onclick="history.go(-1); return false;"%'], $where);
        }
    }
}
