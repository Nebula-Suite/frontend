<?php

declare(strict_types=1);

namespace Nebula\CspUtilities\Test\Unit;

use Magento\Csp\Model\Collector\CompositeMerger;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http;
use Nebula\CspUtilities\Plugin\PageCachePolicies;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * A full page cache entry carries the CSP hashes its own miss produced, and only those.
 */
#[AllowMockObjectsWithoutExpectations]
final class PageCachePoliciesTest extends TestCase
{
    private function collector(): DynamicCollector
    {
        return new DynamicCollector(new CompositeMerger([new FetchPolicyMerger()]));
    }

    private function style(string $hash): FetchPolicy
    {
        return new FetchPolicy('style-src', false, [], [], false, false, false, [], [$hash => 'sha256']);
    }

    private function response(): Http
    {
        return $this->getMockBuilder(Http::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
    }

    public function testHitReplaysTheHashesTheMissSaved(): void
    {
        $miss = $this->collector();
        $miss->add($this->style('AAA='));
        $saved = null;
        $response = $this->response();
        (new PageCachePolicies($miss))->aroundProcess(
            $this->createStub(Kernel::class),
            function (Http $r) use (&$saved): void {
                $saved = $r->getHeader(PageCachePolicies::HEADER)->getFieldValue();
            },
            $response
        );

        self::assertNotNull($saved);
        self::assertFalse($response->getHeader(PageCachePolicies::HEADER), 'transport header removed from the live response');

        $hit = $this->collector();
        $cached = $this->response();
        $cached->setHeader(PageCachePolicies::HEADER, $saved);
        (new PageCachePolicies($hit))->afterLoad($this->createStub(Kernel::class), $cached);

        $policies = $hit->collect();
        self::assertCount(1, $policies);
        self::assertSame(['AAA=' => 'sha256'], $policies[0]->getHashes());
        self::assertFalse($cached->getHeader(PageCachePolicies::HEADER));
    }

    public function testAPageWithoutDynamicPoliciesStoresNoHeader(): void
    {
        $seen = 'unset';
        (new PageCachePolicies($this->collector()))->aroundProcess(
            $this->createStub(Kernel::class),
            function (Http $r) use (&$seen): void {
                $seen = $r->getHeader(PageCachePolicies::HEADER);
            },
            $this->response()
        );

        self::assertFalse($seen);
    }

    public function testACacheMissOrBrokenHeaderRegistersNothing(): void
    {
        $collector = $this->collector();
        $plugin = new PageCachePolicies($collector);
        $kernel = $this->createStub(Kernel::class);
        $broken = $this->response();
        $broken->setHeader(PageCachePolicies::HEADER, '%%%');

        self::assertFalse($plugin->afterLoad($kernel, false));
        $plugin->afterLoad($kernel, $broken);
        self::assertSame([], $collector->collect());
    }
}
