<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

require_once __DIR__ . '/Support/ConfigDataCollectionFactory.php';

use Magento\Config\Model\ResourceModel\Config\Data\Collection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\DataObject;
use Nebula\CookieConsent\Model\StoreTexts;
use PHPUnit\Framework\TestCase;

class StoreTextsTest extends TestCase
{
    /**
     * @param Collection|null $collection
     * @param WriterInterface|null $writer
     * @param TypeListInterface|null $cacheTypeList
     * @return StoreTexts
     */
    private function storeTexts(
        ?Collection $collection = null,
        ?WriterInterface $writer = null,
        ?TypeListInterface $cacheTypeList = null
    ): StoreTexts {
        $collectionFactory = $this->createStub(CollectionFactory::class);
        if ($collection !== null) {
            $collectionFactory->method('create')->willReturn($collection);
        }

        return new StoreTexts(
            $collectionFactory,
            $writer ?? $this->createStub(WriterInterface::class),
            $cacheTypeList ?? $this->createStub(TypeListInterface::class)
        );
    }

    public function testKeysMatchTheFreeModuleTextKeys(): void
    {
        self::assertSame([
            'notice', 'dialog_intro',
            'necessary_title', 'necessary_description',
            'preferences_title', 'preferences_description',
            'statistics_title', 'statistics_description',
            'marketing_title', 'marketing_description',
        ], StoreTexts::keys());
    }

    public function testReadReturnsOnlyKnownKeysAtTheStoreScope(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addScopeFilter')
            ->with('stores', 3, 'nebula_cookie_consent/texts')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            new DataObject(['path' => 'nebula_cookie_consent/texts/notice', 'value' => 'Hallo']),
            new DataObject(['path' => 'nebula_cookie_consent/texts/unknown', 'value' => 'x']),
        ]));

        self::assertSame(['notice' => 'Hallo'], $this->storeTexts($collection)->read(3));
    }

    public function testReadUsesTheDefaultScopeForStoreZero(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addScopeFilter')
            ->with('default', 0, 'nebula_cookie_consent/texts')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        self::assertSame([], $this->storeTexts($collection)->read(0));
    }

    public function testSaveWritesFilledTextsDeletesEmptyOnesAndSkipsUnposted(): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects(self::once())->method('save')
            ->with('nebula_cookie_consent/texts/notice', 'We use cookies.', 'stores', 2);
        $writer->expects(self::once())->method('delete')
            ->with('nebula_cookie_consent/texts/marketing_title', 'stores', 2);
        $cacheTypeList = $this->createMock(TypeListInterface::class);
        $cacheTypeList->expects(self::once())->method('cleanType')->with('config');
        $cacheTypeList->expects(self::once())->method('invalidate')->with('full_page');

        $this->storeTexts(null, $writer, $cacheTypeList)->save(2, [
            'notice' => '  We use cookies.  ',
            'marketing_title' => '   ',
            'form_key' => 'ignored',
        ]);
    }

    public function testCleanFoldsTitlesToOneCappedLine(): void
    {
        self::assertSame('Ads and tracking', StoreTexts::clean('marketing_title', "Ads\n and\ttracking "));
        self::assertSame(StoreTexts::TITLE_MAX_LENGTH, mb_strlen(StoreTexts::clean('necessary_title', str_repeat('é', 200))));
    }

    public function testCleanKeepsLineBreaksInTextsAndCapsThem(): void
    {
        self::assertSame("One\nTwo", StoreTexts::clean('dialog_intro', " One\nTwo "));
        self::assertSame(StoreTexts::TEXT_MAX_LENGTH, mb_strlen(StoreTexts::clean('notice', str_repeat('a', 5000))));
        self::assertSame('', StoreTexts::clean('notice', ['not', 'a', 'string']));
    }
}
