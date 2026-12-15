<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\RobotsTxt;

use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\HTTP\ClientFactory;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\UrlCheck;
use PHPUnit\Framework\TestCase;

class UrlCheckTest extends TestCase
{
    private function check(ClientInterface $client): UrlCheck
    {
        $factory = $this->createStub(ClientFactory::class);
        $factory->method('create')->willReturn($client);

        return new UrlCheck($factory);
    }

    public function testA200IsNoProblem(): void
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('getStatus')->willReturn(200);

        self::assertNull($this->check($client)->problem('https://shop.test/sitemap.xml'));
    }

    public function testA404IsReportedWithItsStatus(): void
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('getStatus')->willReturn(404);

        self::assertSame('Answers HTTP 404', $this->check($client)->problem('https://shop.test/pub/sitemap.xml'));
    }

    public function testAConnectionErrorIsReported(): void
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('get')->willThrowException(new \Exception('Could not resolve host'));

        self::assertSame('No answer: Could not resolve host', $this->check($client)->problem('https://nowhere.test/sitemap.xml'));
    }
}
