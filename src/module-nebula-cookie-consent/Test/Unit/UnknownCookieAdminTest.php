<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Controller\Adminhtml\UnknownCookie\Index;
use Nebula\CookieConsent\Controller\Adminhtml\UnknownCookie\MassClassify;
use Nebula\CookieConsent\Controller\Adminhtml\UnknownCookie\MassIgnore;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog;
use Nebula\CookieConsent\Model\UnknownCookies;
use PHPUnit\Framework\TestCase;

/** The queue screen's wiring: one ACL resource, registered aliases, a schema without personal data. */
class UnknownCookieAdminTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const GRID = self::ROOT . '/view/adminhtml/grid/nebula_cookie_consent_unknown_cookie_listing.json';

    /**
     * @return array<string, mixed>
     */
    private function grid(): array
    {
        return json_decode((string) file_get_contents(self::GRID), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testOneDeclaredResourceGatesScreenActionsMenuAndGrid(): void
    {
        $resource = Index::ADMIN_RESOURCE;
        self::assertSame($resource, MassClassify::ADMIN_RESOURCE);
        self::assertSame($resource, MassIgnore::ADMIN_RESOURCE);
        self::assertSame($resource, $this->grid()['acl']);

        $acl = simplexml_load_file(self::ROOT . '/etc/acl.xml');
        self::assertNotFalse($acl);
        self::assertCount(1, $acl->xpath(sprintf('//resource[@id="%s"]', $resource)) ?: []);

        $menu = simplexml_load_file(self::ROOT . '/etc/adminhtml/menu.xml');
        self::assertNotFalse($menu);
        $entry = $menu->xpath('//add[@id="Nebula_CookieConsent::unknown_cookies"]')[0] ?? null;
        self::assertNotNull($entry);
        self::assertSame($resource, (string) $entry['resource']);
        self::assertSame('Magento_Backend::stores_settings', (string) $entry['parent']);
        self::assertSame('', (string) $entry['dependsOnModule']);
    }

    public function testGridAliasesAreRegistered(): void
    {
        $grid = $this->grid();
        $di = (string) file_get_contents(self::ROOT . '/etc/di.xml');
        $aliases = [
            $grid['dataSource']['config']['collection'],
            $grid['columns']['status']['filterOptionsSource'],
            $grid['settings']['massActions'][0]['additional'][0]['optionsSource'],
        ];
        foreach ($aliases as $alias) {
            self::assertStringContainsString('<item name="' . $alias . '"', $di, $alias);
        }
    }

    public function testMassActionUrlsPointAtTheControllers(): void
    {
        $urls = array_column($this->grid()['settings']['massActions'], 'url');

        self::assertSame(['nebula_cookieconsent/unknowncookie/massClassify', 'nebula_cookieconsent/unknowncookie/massIgnore'], $urls);
        self::assertTrue(class_exists(MassClassify::class) && class_exists(MassIgnore::class));
    }

    public function testIdsKeepPositiveUniqueIntegers(): void
    {
        self::assertSame([3, 5], MassClassify::ids(['3', 5, '3', 0, -1, 'x']));
        self::assertSame([], MassClassify::ids('3'));
    }

    public function testQueueStoresNoVisitorData(): void
    {
        $xml = simplexml_load_file(self::ROOT . '/etc/db_schema.xml');
        self::assertNotFalse($xml);
        $columns = array_map(
            static fn ($c): string => (string) $c['name'],
            $xml->xpath(sprintf('//table[@name="%s"]/column', UnknownCookies::TABLE)) ?: []
        );
        self::assertSame(['entity_id', 'store_id', 'name', 'status', 'reports', 'first_seen_at', 'last_seen_at'], $columns);
        self::assertSame([], preg_grep(ConsentLog::PERSONAL_DATA_PATTERN, $columns));

        $whitelist = json_decode((string) file_get_contents(self::ROOT . '/etc/db_schema_whitelist.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($columns, array_keys($whitelist[UnknownCookies::TABLE]['column']));
    }
}
