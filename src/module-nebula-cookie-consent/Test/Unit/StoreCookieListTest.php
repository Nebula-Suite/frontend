<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

require_once __DIR__ . '/Support/ConfigDataCollectionFactory.php';

use Magento\Config\Model\ResourceModel\Config\Data\Collection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\DataObject;
use Nebula\CookieConsent\Model\StoreCookieList;
use PHPUnit\Framework\TestCase;

class StoreCookieListTest extends TestCase
{
    /**
     * @param Collection|null $collection
     * @param WriterInterface|null $writer
     * @param TypeListInterface|null $cacheTypeList
     * @return StoreCookieList
     */
    private function storeCookieList(
        ?Collection $collection = null,
        ?WriterInterface $writer = null,
        ?TypeListInterface $cacheTypeList = null
    ): StoreCookieList {
        $collectionFactory = $this->createStub(CollectionFactory::class);
        if ($collection !== null) {
            $collectionFactory->method('create')->willReturn($collection);
        }

        return new StoreCookieList(
            $collectionFactory,
            $writer ?? $this->createStub(WriterInterface::class),
            $cacheTypeList ?? $this->createStub(TypeListInterface::class)
        );
    }

    /**
     * @param string $scope
     * @param int $scopeId
     * @param list<DataObject> $rows
     * @return Collection
     */
    private function collection(string $scope, int $scopeId, array $rows): Collection
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addScopeFilter')
            ->with($scope, $scopeId, 'nebula_cookie_consent/cookies')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($rows));

        return $collection;
    }

    public function testPathIsTheOneTheFreeModuleReads(): void
    {
        self::assertSame('nebula_cookie_consent/cookies/list', StoreCookieList::PATH);
    }

    public function testReadReturnsNullWhenTheStoreViewInherits(): void
    {
        self::assertNull($this->storeCookieList($this->collection('stores', 3, []))->read(3));
    }

    public function testReadReturnsTheCleanedListStoredAtTheScope(): void
    {
        $json = '[{"category":"statistics","name":"_ga","provider":"Google","purpose":"Analytics","duration":"2 years"},'
            . '{"category":"statistics","name":""}]';
        $collection = $this->collection('default', 0, [
            new DataObject(['path' => 'nebula_cookie_consent/cookies/list', 'value' => $json]),
        ]);

        self::assertSame([[
            'category' => 'statistics',
            'name' => '_ga',
            'provider' => 'Google',
            'purpose' => 'Analytics',
            'duration' => '2 years',
        ]], $this->storeCookieList($collection)->read(0));
    }

    public function testReadTreatsAStoredEmptyOrBrokenListAsAnOwnEmptyList(): void
    {
        $collection = $this->collection('stores', 2, [
            new DataObject(['path' => 'nebula_cookie_consent/cookies/list', 'value' => 'not json']),
        ]);

        self::assertSame([], $this->storeCookieList($collection)->read(2));
    }

    public function testSaveWritesTheCleanedListAsJson(): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects(self::once())->method('save')->with(
            'nebula_cookie_consent/cookies/list',
            '[{"category":"marketing","name":"fr","provider":"Meta","purpose":"Ads","duration":"3 months"}]',
            'stores',
            4
        );
        $writer->expects(self::never())->method('delete');
        $cacheTypeList = $this->createMock(TypeListInterface::class);
        $cacheTypeList->expects(self::once())->method('cleanType')->with('config');
        $cacheTypeList->expects(self::once())->method('invalidate')->with('full_page');

        $this->storeCookieList(null, $writer, $cacheTypeList)->save(4, [
            ['category' => 'marketing', 'name' => ' fr ', 'provider' => 'Meta', 'purpose' => 'Ads', 'duration' => '3 months'],
        ]);
    }

    public function testSaveKeepsAnEmptyListSoTheScopeShowsNoCookies(): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects(self::once())->method('save')->with('nebula_cookie_consent/cookies/list', '[]', 'default', 0);

        $this->storeCookieList(null, $writer)->save(0, []);
    }

    public function testSaveNullDeletesTheRowSoTheStoreViewInherits(): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects(self::once())->method('delete')->with('nebula_cookie_consent/cookies/list', 'stores', 5);
        $writer->expects(self::never())->method('save');

        $this->storeCookieList(null, $writer)->save(5, null);
    }

    public function testCleanDropsNamelessAndUnknownCategoryRowsAndFoldsLines(): void
    {
        self::assertSame([[
            'category' => 'necessary',
            'name' => 'form_key',
            'provider' => 'This shop',
            'purpose' => 'Keeps forms safe',
            'duration' => '',
        ]], StoreCookieList::clean([
            'not a row',
            ['category' => 'necessary', 'name' => '  '],
            ['category' => 'tracking', 'name' => 'x'],
            ['category' => 'necessary', 'name' => 'form_key', 'provider' => 'This shop', 'purpose' => "Keeps\n forms  safe", 'duration' => ['x']],
        ]));
    }

    public function testCleanCapsFieldsAndRows(): void
    {
        $row = ['category' => 'preferences', 'name' => str_repeat('é', 500), 'purpose' => str_repeat('a', 900)];
        $list = StoreCookieList::clean(array_fill(0, StoreCookieList::MAX_ROWS + 5, $row));

        self::assertCount(StoreCookieList::MAX_ROWS, $list);
        self::assertSame(StoreCookieList::MAX_LENGTHS['name'], mb_strlen($list[0]['name']));
        self::assertSame(StoreCookieList::MAX_LENGTHS['purpose'], mb_strlen($list[0]['purpose']));
    }
}
