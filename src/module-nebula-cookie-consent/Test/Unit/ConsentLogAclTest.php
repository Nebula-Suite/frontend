<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Controller\Adminhtml\Log\Index;
use PHPUnit\Framework\TestCase;

/**
 * The grid screen, its menu entry and its grid definition all name the same ACL resource, and
 * that resource is declared. The role test on a live admin is in the PR's witness.
 */
class ConsentLogAclTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testOneDeclaredResourceGatesTheScreen(): void
    {
        $resource = Index::ADMIN_RESOURCE;
        self::assertSame('Nebula_CookieConsent::log', $resource);

        $acl = simplexml_load_file(self::ROOT . '/etc/acl.xml');
        self::assertNotFalse($acl);
        self::assertCount(1, $acl->xpath(sprintf('//resource[@id="%s"]', $resource)) ?: []);

        $menu = simplexml_load_file(self::ROOT . '/etc/adminhtml/menu.xml');
        self::assertNotFalse($menu);
        self::assertSame($resource, (string) ($menu->xpath('//add')[0]['resource'] ?? ''));

        $grid = json_decode(
            (string) file_get_contents(self::ROOT . '/view/adminhtml/grid/nebula_consent_log_listing.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame($resource, $grid['acl']);
    }
}
