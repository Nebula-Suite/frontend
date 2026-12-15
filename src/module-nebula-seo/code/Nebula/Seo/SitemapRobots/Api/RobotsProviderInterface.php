<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Api;

use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;

/**
 * One source of robots directives for a page, registered in the robots pool (etc/di.xml,
 * Model\Robots\RobotsPool). Landing pages and Pro modules add providers instead of calling
 * PageConfig::setRobots() themselves.
 *
 * An override provider returns a full value (INDEX,FOLLOW and so on); the first non-null one in
 * sort order wins. A restrict provider returns the directives it requires, such as NOINDEX; the pool
 * adds them to the winning value, so a restrict provider can only make a page stricter.
 */
interface RobotsProviderInterface
{
    /**
     * @return string|null Comma separated directives, or null when this provider has no opinion.
     */
    public function provide(RobotsContext $context): ?string;
}
