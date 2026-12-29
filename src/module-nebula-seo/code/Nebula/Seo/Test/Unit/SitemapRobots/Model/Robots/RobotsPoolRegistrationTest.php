<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Robots;

use PHPUnit\Framework\TestCase;

class RobotsPoolRegistrationTest extends TestCase
{
    /**
     * An area di.xml that sets the pool's `providers` argument replaces the whole global list in that
     * area instead of adding to it, so every provider registered globally silently stops running.
     */
    public function testPoolProvidersAreRegisteredInTheGlobalDiOnly(): void
    {
        $etc = dirname(__DIR__, 5) . '/etc';
        $areaFiles = glob($etc . '/*/di.xml') ?: [];

        foreach ($areaFiles as $file) {
            $xml = (string) file_get_contents($file);
            self::assertStringNotContainsString(
                'Model\Robots\RobotsPool"',
                $xml,
                $file . ' must not configure RobotsPool: an area array argument replaces the global providers'
            );
        }
        self::assertNotSame([], $areaFiles);
    }

    /**
     * The private URLs robots.txt preset leaves these pages fetchable, so NOINDEX has to keep them out.
     */
    public function testSearchPagesAreRegisteredForNoindex(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 5) . '/etc/di.xml');
        self::assertNotFalse($di);
        $actions = $di->xpath(
            '//virtualType[@name="Nebula\Seo\SitemapRobots\Model\Robots\Provider\SearchResults"]'
            . '/arguments/argument[@name="actions"]/item'
        );

        self::assertSame(
            ['catalogsearch_result_index', 'catalogsearch_advanced_result', 'search_term_popular'],
            array_map('strval', $actions)
        );
    }
}
