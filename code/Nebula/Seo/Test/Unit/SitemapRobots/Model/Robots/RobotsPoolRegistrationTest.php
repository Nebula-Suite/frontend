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
}
