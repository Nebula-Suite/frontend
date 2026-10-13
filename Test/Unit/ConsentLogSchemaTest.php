<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use PHPUnit\Framework\TestCase;

/** Owner decision 5: the log stores a random consent id only. Nothing that points at a person. */
class ConsentLogSchemaTest extends TestCase
{
    private const FORBIDDEN = '/ip|addr|agent|ua$|customer|email|user|session|fingerprint|device|host/i';

    /** @return list<string> */
    private function columns(): array
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/db_schema.xml');
        self::assertNotFalse($xml);
        $names = [];
        foreach ($xml->xpath('//table[@name="nebula_consent_log"]/column') ?: [] as $column) {
            $names[] = (string) $column['name'];
        }

        return $names;
    }

    public function testLogStoresNoVisitorIdentifierBesidesTheConsentId(): void
    {
        $columns = $this->columns();
        self::assertSame(
            ['log_id', 'consent_id', 'categories', 'schema_version', 'policy_version', 'store_id', 'created_at'],
            $columns
        );
        foreach ($columns as $name) {
            self::assertDoesNotMatchRegularExpression(self::FORBIDDEN, $name, "Column $name may identify a visitor.");
        }
    }

    public function testWhitelistMatchesTheSchema(): void
    {
        $whitelist = json_decode(
            (string) file_get_contents(__DIR__ . '/../../etc/db_schema_whitelist.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame($this->columns(), array_keys($whitelist['nebula_consent_log']['column']));
    }
}
