<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Plugin\Cms;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Seo\SitemapRobots\Plugin\Cms\AddRobotsToPageForm;
use Nebula\Theme\Model\DataProvider\CmsPageProvider;
use PHPUnit\Framework\TestCase;

class AddRobotsToPageFormTest extends TestCase
{
    /** @var list<int> */
    private array $asked = [];

    /**
     * @param array<string, mixed> $result What the page provider returned.
     * @param mixed $stored What cms_page.nebula_robots holds.
     * @return array<string, mixed>
     */
    private function apply(array $result, mixed $stored): array
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(function (string $cond, int $id) use ($select) {
            $this->asked[] = $id;

            return $select;
        });

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($stored);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return (new AddRobotsToPageForm($resource))
            ->afterGetData($this->createStub(CmsPageProvider::class), $result);
    }

    public function testAddsTheStoredValue(): void
    {
        $result = $this->apply(['page_id' => '9', 'title' => 'Over ons'], 'NOINDEX,FOLLOW');

        self::assertSame(['page_id' => '9', 'title' => 'Over ons', 'nebula_robots' => 'NOINDEX,FOLLOW'], $result);
        self::assertSame([9], $this->asked);
    }

    public function testAnEmptyColumnOpensOnTheDefault(): void
    {
        self::assertSame('', $this->apply(['page_id' => '9'], null)['nebula_robots']);
        self::assertSame('', $this->apply(['page_id' => '9'], false)['nebula_robots']);
    }

    public function testANewPageIsLeftAlone(): void
    {
        self::assertSame([], $this->apply([], 'NOINDEX,FOLLOW'));
        self::assertSame([], $this->asked);
    }
}
