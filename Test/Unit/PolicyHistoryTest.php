<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Controller\Adminhtml\Policy\Index;
use Nebula\CookieConsent\Controller\Adminhtml\Policy\Publish;
use PHPUnit\Framework\TestCase;

/** The history table matches its whitelist, and its screens name declared ACL resources. */
class PolicyHistoryTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testWhitelistMatchesTheSchema(): void
    {
        $xml = simplexml_load_file(self::ROOT . '/etc/db_schema.xml');
        self::assertNotFalse($xml);
        $columns = [];
        foreach ($xml->xpath('//table[@name="nebula_consent_policy"]/column') ?: [] as $column) {
            $columns[] = (string) $column['name'];
        }
        self::assertSame(
            ['policy_id', 'store_id', 'policy_version', 'content_hash', 'notice', 'content', 'created_at'],
            $columns
        );

        $whitelist = json_decode((string) file_get_contents(self::ROOT . '/etc/db_schema_whitelist.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($columns, array_keys($whitelist['nebula_consent_policy']['column']));
    }

    public function testPublishIsAChildOfTheHistoryResource(): void
    {
        $acl = simplexml_load_file(self::ROOT . '/etc/acl.xml');
        self::assertNotFalse($acl);
        self::assertCount(1, $acl->xpath(sprintf('//resource[@id="%s"]', Index::ADMIN_RESOURCE)) ?: []);
        self::assertCount(
            1,
            $acl->xpath(sprintf('//resource[@id="%s"]/resource[@id="%s"]', Index::ADMIN_RESOURCE, Publish::ADMIN_RESOURCE)) ?: []
        );
    }

    public function testMenuAndGridNameTheHistoryResource(): void
    {
        $menu = simplexml_load_file(self::ROOT . '/etc/adminhtml/menu.xml');
        self::assertNotFalse($menu);
        $entry = $menu->xpath('//add[@id="Nebula_CookieConsent::policy"]')[0] ?? null;
        self::assertNotNull($entry);
        self::assertSame(Index::ADMIN_RESOURCE, (string) $entry['resource']);

        $grid = json_decode(
            (string) file_get_contents(self::ROOT . '/view/adminhtml/grid/nebula_consent_policy_listing.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame(Index::ADMIN_RESOURCE, $grid['acl']);
        self::assertSame('nebula_consent/policy/publish', $grid['settings']['buttons'][0]['url']);
    }

    public function testPublishButtonIsGatedOnTheDeclaredPublishResource(): void
    {
        $grid = json_decode(
            (string) file_get_contents(self::ROOT . '/view/adminhtml/grid/nebula_consent_policy_listing.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $buttons = array_values(array_filter(
            $grid['settings']['buttons'],
            static fn (array $button): bool => $button['url'] === 'nebula_consent/policy/publish'
        ));
        self::assertCount(1, $buttons);
        self::assertSame(Publish::ADMIN_RESOURCE, $buttons[0]['acl'] ?? null);
        self::assertSame('Nebula_CookieConsent::policy_publish', Publish::ADMIN_RESOURCE);

        $acl = simplexml_load_file(self::ROOT . '/etc/acl.xml');
        self::assertNotFalse($acl);
        self::assertCount(1, $acl->xpath(sprintf('//resource[@id="%s"]', $buttons[0]['acl'])) ?: []);
    }
}
