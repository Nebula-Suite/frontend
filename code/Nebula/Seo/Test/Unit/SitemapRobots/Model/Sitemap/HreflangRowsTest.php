<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\Sitemap;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sitemap\Model\Batch\Sitemap as CoreBatchSitemap;
use Magento\Sitemap\Model\Sitemap as CoreSitemap;
use Nebula\Seo\SitemapRobots\Model\Batch\Sitemap as BatchSitemap;
use Nebula\Seo\SitemapRobots\Model\Sitemap;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangLinks;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangRows;
use Nebula\Seo\SitemapRobots\Model\Sitemap\Status;
use PHPUnit\Framework\TestCase;

class HreflangRowsTest extends TestCase
{
    private const LINKS = '<xhtml:link rel="alternate" hreflang="nl" href="https://nl.test/a.html"/>';

    private ?ObjectManagerInterface $previous = null;

    private Status $status;

    protected function setUp(): void
    {
        try {
            $this->previous = ObjectManager::getInstance();
        } catch (\RuntimeException) {
            $this->previous = null;
        }
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null) {
            ObjectManager::setInstance($this->previous);
        }
    }

    private function useLinks(bool $enabled): void
    {
        $links = $this->createStub(HreflangLinks::class);
        $links->method('isEnabled')->willReturn($enabled);
        $links->method('render')->willReturnCallback(
            static fn (int $storeId, string $url) => $url === 'a.html' ? self::LINKS : ''
        );
        $this->status = $this->createMock(Status::class);
        $services = [HreflangLinks::class => $links, Status::class => $this->status, EntityIndex::class => new EntityIndex()];

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(static fn (string $type) => $services[$type]);
        ObjectManager::setInstance($objectManager);
    }

    public function testBothGenerationMethodsShareTheRows(): void
    {
        $this->assertTrue(is_subclass_of(Sitemap::class, CoreSitemap::class));
        $this->assertTrue(is_subclass_of(BatchSitemap::class, CoreBatchSitemap::class));
        $this->assertContains(HreflangRows::class, class_uses(Sitemap::class));
        $this->assertContains(HreflangRows::class, class_uses(BatchSitemap::class));
    }

    public function testAppendsLinksInsideTheUrlAndAddsTheNamespace(): void
    {
        $this->useLinks(true);
        $sitemap = new FakeSitemap();

        $sitemap->init();
        $this->assertStringStartsWith(
            '<urlset xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns=',
            $sitemap->openTag()
        );
        $this->assertSame('<url><loc>a.html</loc>' . self::LINKS . '</url>', $sitemap->row('a.html'));
        $this->assertSame('<url><loc>b.html</loc></url>', $sitemap->row('b.html'));
    }

    public function testCoreOutputWhenOffAndStatusCountsEveryRow(): void
    {
        $this->useLinks(false);
        $sitemap = new FakeSitemap();
        $sitemap->rows = ['a.html', 'b.html'];
        $this->status->expects($this->once())->method('recordSuccess')->with(3, 2, false);

        $sitemap->generateXml();

        $this->assertSame('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $sitemap->openTag());
        $this->assertSame(['<url><loc>a.html</loc></url>', '<url><loc>b.html</loc></url>'], $sitemap->written);
    }
}

/**
 * The parts of core's sitemap the trait builds on.
 */
class FakeSitemapBase
{
    public const TYPE_URL = 'url';
    public const OPEN_TAG_KEY = 'start';

    /** @var array<string, array<string, string>> */
    protected $_tags = [];

    /** @var list<string> */
    public array $rows = [];

    /** @var list<string> */
    public array $written = [];

    public function getId(): int
    {
        return 3;
    }

    public function getStoreId(): int
    {
        return 1;
    }

    public function generateXml()
    {
        $this->_initSitemapItems();
        foreach ($this->rows as $url) {
            $this->written[] = $this->_getSitemapRow($url);
        }
        return $this;
    }

    protected function _initSitemapItems()
    {
        $this->_tags[self::TYPE_URL][self::OPEN_TAG_KEY] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    }

    protected function _getSitemapRow($url, $lastmod = null, $changefreq = null, $priority = null, $images = null)
    {
        return '<url><loc>' . $url . '</loc></url>';
    }
}

class FakeSitemap extends FakeSitemapBase
{
    use HreflangRows;

    public function init(): void
    {
        $this->_initSitemapItems();
    }

    public function row(string $url): string
    {
        return $this->_getSitemapRow($url);
    }

    public function openTag(): string
    {
        return $this->_tags[self::TYPE_URL][self::OPEN_TAG_KEY];
    }
}
