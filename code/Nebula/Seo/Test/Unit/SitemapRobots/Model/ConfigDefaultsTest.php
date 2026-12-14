<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model;

use PHPUnit\Framework\TestCase;

class ConfigDefaultsTest extends TestCase
{
    private function default(string $path): ?string
    {
        $xml = simplexml_load_file(dirname(__DIR__, 4) . '/etc/config.xml');
        $node = $xml->xpath('/config/default/' . $path);

        return $node === false || $node === [] ? null : (string) $node[0];
    }

    public function testSitemapAndRobotsExtensionsAreOnByDefault(): void
    {
        self::assertSame('1', $this->default('nebula_sitemap_robots/general/enabled'));
    }

    public function testRobotsTxtListsGeneratedSitemapsByDefault(): void
    {
        self::assertSame('1', $this->default('sitemap/search_engines/submission_robots'));
    }
}
