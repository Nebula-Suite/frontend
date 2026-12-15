<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\PolicyPublisher;
use Nebula\CookieConsent\Model\ResourceModel\PolicyVersion;
use Nebula\CookieConsent\ViewModel\Consent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PolicyPublisherTest extends TestCase
{
    /** @var PolicyVersion&MockObject */
    private PolicyVersion $history;

    /** @var WriterInterface&MockObject */
    private WriterInterface $writer;

    /** @var TypeListInterface&MockObject */
    private TypeListInterface $cacheTypeList;

    protected function setUp(): void
    {
        $this->history = $this->createMock(PolicyVersion::class);
        $this->history->method('atomic')->willReturnCallback(static fn (callable $work) => $work());
        $this->writer = $this->createMock(WriterInterface::class);
        $this->cacheTypeList = $this->createMock(TypeListInterface::class);
    }

    /**
     * @param array<int, bool> $enabledByStore
     * @param int $configuredVersion
     * @return PolicyPublisher
     */
    private function publisher(array $enabledByStore, int $configuredVersion = 1): PolicyPublisher
    {
        $stores = [];
        foreach (array_keys($enabledByStore) as $storeId) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn((string) $storeId);
            $stores[] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnCallback(fn (?int $id): bool => $enabledByStore[$id] ?? false);
        $config->method('getPrivacyUrl')->willReturn('https://shop.test/privacy');
        $config->method('getPolicyVersion')->willReturn($configuredVersion);

        $consent = $this->createStub(Consent::class);
        $consent->method('getNoticeHtml')->willReturn('We use cookies.');
        $consent->method('getDialogIntro')->willReturn('Choose.');
        $consent->method('getCategories')->willReturn([]);
        $consent->method('getCookies')->willReturn([]);

        return new PolicyPublisher(
            $storeManager,
            $this->createStub(Emulation::class),
            $consent,
            $config,
            $this->writer,
            $this->cacheTypeList,
            $this->history
        );
    }

    private function currentHash(): string
    {
        $snapshot = $this->publisher([1 => true])->snapshot(1);

        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function testStoreWithoutHistoryIsPublishedAboveTheConfiguredVersion(): void
    {
        $this->history->method('getLatest')->willReturn(null);
        $this->history->expects(self::once())->method('addVersion')
            ->with(1, 4, self::matchesRegularExpression('/^[0-9a-f]{64}$/'), 'We use cookies.', self::stringContains('"notice":"We use cookies."'));
        $this->writer->expects(self::once())->method('save')
            ->with('nebula_cookie_consent/general/policy_version', '4', 'stores', 1);
        $this->cacheTypeList->expects(self::once())->method('cleanType')->with('config');
        $this->cacheTypeList->expects(self::once())->method('invalidate')->with('full_page');

        self::assertSame([1 => 4], $this->publisher([1 => true], 3)->publishChanged());
    }

    public function testUnchangedTextsPublishNothing(): void
    {
        $hash = $this->currentHash();
        $this->history->method('getLatest')->willReturn(['policy_version' => 2, 'content_hash' => $hash]);
        $this->history->expects(self::never())->method('addVersion');
        $this->writer->expects(self::never())->method('save');
        $this->cacheTypeList->expects(self::never())->method('cleanType');

        self::assertSame([], $this->publisher([1 => true], 2)->publishChanged());
    }

    public function testChangedTextsTakeTheHigherOfHistoryAndConfigPlusOne(): void
    {
        $this->history->method('getLatest')->willReturn(['policy_version' => 7, 'content_hash' => str_repeat('0', 64)]);
        $this->history->expects(self::once())->method('addVersion')->with(1, 8);
        $this->writer->expects(self::once())->method('save')
            ->with('nebula_cookie_consent/general/policy_version', '8', 'stores', 1);

        self::assertSame([1 => 8], $this->publisher([1 => true], 2)->publishChanged());
    }

    public function testDisabledStoreViewIsSkipped(): void
    {
        $this->history->method('getLatest')->willReturn(null);
        $this->history->expects(self::once())->method('addVersion')->with(2);

        self::assertSame([2 => 2], $this->publisher([1 => false, 2 => true])->publishChanged());
    }

    public function testFailedPointerSaveIsNotSwallowedAndFlushesNothing(): void
    {
        $this->history->method('getLatest')->willReturn(null);
        $this->writer->method('save')->willThrowException(new \RuntimeException('db gone'));
        $this->cacheTypeList->expects(self::never())->method('cleanType');

        $this->expectException(\RuntimeException::class);
        $this->publisher([1 => true])->publishChanged();
    }
}
