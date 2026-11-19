<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Controller\Adminhtml\Log\Index;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog;
use PHPUnit\Framework\TestCase;

/**
 * The export is Nebula_Grid's own (nebula/grid/export). It exports the grid definition's columns,
 * filtered by the grid's filters and gated by the grid's ACL, so the definition is what is pinned.
 */
class ConsentLogExportTest extends TestCase
{
    /** @return array<string, mixed> */
    private function grid(): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__ . '/../../view/adminhtml/grid/nebula_consent_log_listing.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function testDateRangeComesFromTheCreatedAtDateFilter(): void
    {
        self::assertSame('date', $this->grid()['columns']['created_at']['filter']);
    }

    public function testExportIsGatedByTheLogResource(): void
    {
        self::assertSame(Index::ADMIN_RESOURCE, $this->grid()['acl']);
        self::assertSame('Nebula_CookieConsent::log', $this->grid()['acl']);
    }

    public function testExportedColumnsHoldNoPersonalData(): void
    {
        foreach (array_keys($this->grid()['columns']) as $column) {
            self::assertDoesNotMatchRegularExpression(
                ConsentLog::PERSONAL_DATA_PATTERN,
                (string) $column,
                "Grid column $column would reach the CSV export."
            );
        }
    }
}
