<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\KnownCookies;
use Nebula\CookieConsent\Model\StoreCookieList;
use Nebula\CookieConsent\Model\UnknownCookies;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** One set of mocks serves every case; each case sets expectations only on what it checks. */
#[AllowMockObjectsWithoutExpectations]
class UnknownCookiesTest extends TestCase
{
    /** @var AdapterInterface&MockObject */
    private AdapterInterface $connection;

    /** @var StoreCookieList&MockObject */
    private StoreCookieList $cookieList;

    /** @var Config&MockObject */
    private Config $config;

    /** @var CacheInterface&MockObject */
    private CacheInterface $cache;

    protected function setUp(): void
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('limit')->willReturnSelf();
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);
        $this->cookieList = $this->createMock(StoreCookieList::class);
        $this->config = $this->createMock(Config::class);
        $this->cache = $this->createMock(CacheInterface::class);
    }

    private function model(): UnknownCookies
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new UnknownCookies($resource, $this->config, new KnownCookies(), $this->cookieList, $this->cache);
    }

    /**
     * @param array<int, list<array<string, string>>|null> $lists stored lists keyed by store id
     */
    private function lists(array $lists): void
    {
        $this->cookieList->method('read')->willReturnCallback(static fn (int $id): ?array => $lists[$id] ?? null);
    }

    private function queued(int $storeId, string $name): void
    {
        $this->connection->method('fetchRow')->willReturn(['store_id' => (string) $storeId, 'name' => $name]);
    }

    public function testCleanNamesKeepsOnlyValidUniqueNames(): void
    {
        $names = ['_ga', '_ga', 'a=b', 'has space', '', str_repeat('x', 121), 42, ['x'], 'ok-name.1'];

        self::assertSame(['_ga', 'ok-name.1'], UnknownCookies::cleanNames($names));
    }

    public function testUnknownOfDropsExactStarAndPlaceholderMatches(): void
    {
        $known = ['_ga', '_gcl_*', '_ga_<container id>', '_pk_id.<site>.<hash>', ''];
        $names = ['_ga', '_ga_ABC', '_ga_', '_gcl_au', '_pk_id.1.ab', '_gid', 'x'];

        self::assertSame(['_ga_', '_gid', 'x'], UnknownCookies::unknownOf($names, $known));
    }

    public function testUnknownOfIgnoresWildcardsWithAShortFixedStart(): void
    {
        self::assertSame(['abc', 'zz9'], UnknownCookies::unknownOf(['abc', 'zz9'], ['*', 'z*', '<id>', 'ab<x>']));
    }

    public function testKnownNamesAreTheDeclaredList(): void
    {
        $this->config->method('getCookieList')->with(3)->willReturn([['name' => 'a'], ['name' => 'a'], ['name' => 'b']]);

        self::assertSame(['a', 'b'], $this->model()->knownNames(3));
    }

    public function testKnownNamesFallBackToTheShippedListLikeTheStorefront(): void
    {
        $this->config->method('getCookieList')->willReturn([]);

        $known = $this->model()->knownNames(1);
        self::assertContains('PHPSESSID', $known);
        self::assertContains('_ga_<container id>', $known);
        self::assertSame([], UnknownCookies::unknownOf(['_ga_X1', 'PHPSESSID'], $known));
    }

    public function testClassifySeedsAnUndeclaredListWithTheKnownCookies(): void
    {
        $this->queued(2, 'mystery');
        $this->lists([]);
        $saved = null;
        $this->cookieList->expects(self::once())->method('save')
            ->willReturnCallback(function (int $scope, array $rows) use (&$saved): void {
                $saved = [$scope, $rows];
            });
        $this->connection->expects(self::once())->method('delete')->with(UnknownCookies::TABLE, ['entity_id = ?' => 7]);

        self::assertSame('mystery', $this->model()->classify(7, 'marketing'));
        self::assertSame(0, $saved[0]);
        $names = array_column($saved[1], 'name');
        self::assertContains('PHPSESSID', $names);
        self::assertSame('mystery', end($names));
        self::assertSame('marketing', end($saved[1])['category']);
    }

    public function testClassifyAppendsToTheStoreViewsOwnList(): void
    {
        $this->queued(2, 'mystery');
        $own = [['category' => 'necessary', 'name' => 'a', 'provider' => '', 'purpose' => '', 'duration' => '']];
        $this->lists([2 => $own, 0 => [['category' => 'necessary', 'name' => 'd']]]);
        $this->cookieList->expects(self::once())->method('save')->with(2, [
            $own[0],
            ['category' => 'statistics', 'name' => 'mystery', 'provider' => '', 'purpose' => '', 'duration' => ''],
        ]);

        self::assertSame('mystery', $this->model()->classify(7, 'statistics'));
    }

    public function testClassifyOfANameAlreadyListedOnlyLeavesTheQueue(): void
    {
        $this->queued(0, 'a');
        $this->lists([0 => [['category' => 'necessary', 'name' => 'a']]]);
        $this->cookieList->expects(self::never())->method('save');
        $this->connection->expects(self::once())->method('delete');

        self::assertSame('a', $this->model()->classify(7, 'marketing'));
    }

    public function testClassifyRefusesAnUnknownCategoryAGoneRowAndAFullList(): void
    {
        $this->cookieList->expects(self::never())->method('save');
        $this->connection->expects(self::never())->method('delete');

        $this->queued(0, 'x');
        self::assertNull($this->model()->classify(7, 'everything'));

        $full = array_fill(0, StoreCookieList::MAX_ROWS, ['category' => 'necessary', 'name' => 'n']);
        $this->lists([0 => $full]);
        self::assertNull($this->model()->classify(7, 'marketing'));
    }

    public function testClassifyOfARowThatIsGone(): void
    {
        $this->connection->method('fetchRow')->willReturn(false);

        self::assertNull($this->model()->classify(7, 'marketing'));
    }

    public function testIgnoreOnlyTouchesNewRows(): void
    {
        $this->connection->expects(self::once())->method('update')->with(
            UnknownCookies::TABLE,
            ['status' => 'ignored'],
            ['entity_id = ?' => 7, 'status = ?' => 'new']
        )->willReturn(1);

        self::assertTrue($this->model()->ignore(7));
    }

    public function testReportOverBudgetWritesNothing(): void
    {
        $this->cache->method('load')->willReturn((string) UnknownCookies::REPORTS_PER_MINUTE);
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        self::assertSame(0, $this->model()->report(1, ['x']));
    }

    public function testReportQueuesOnlyUnknownNames(): void
    {
        $this->cache->method('load')->willReturn(false);
        $this->config->method('getCookieList')->willReturn([['name' => 'known']]);
        $this->connection->method('fetchOne')->willReturn('0');
        $this->connection->method('fetchCol')->willReturn([]);
        $this->connection->expects(self::once())->method('insertOnDuplicate')
            ->with(UnknownCookies::TABLE, ['store_id' => 1, 'name' => 'fresh'], self::anything());

        self::assertSame(1, $this->model()->report(1, ['known', 'fresh', 'bad=value']));
    }
}
