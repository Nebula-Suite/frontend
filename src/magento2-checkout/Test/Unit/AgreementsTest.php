<?php

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

use Magento\CheckoutAgreements\Api\CheckoutAgreementsListInterface;
use Magento\CheckoutAgreements\Api\Data\AgreementInterface;
use Magento\CheckoutAgreements\Model\AgreementModeOptions;
use Magento\CheckoutAgreements\Model\Api\SearchCriteria\ActiveStoreAgreementsFilter;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Checkout\ViewModel\Agreements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The terms the payment step shows. Magento refuses the order when a manual agreement is missing from
 * the request, so an agreement this class leaves out is a checkout nobody can complete.
 */
class AgreementsTest extends TestCase
{
    public function testActiveAgreementsAreListedWithTheirMode(): void
    {
        $agreements = $this->viewModel([
            $this->agreement(3, AgreementModeOptions::MODE_MANUAL),
            $this->agreement(7, AgreementModeOptions::MODE_AUTO),
        ]);

        $this->assertSame([3, 7], array_column($agreements->getList(), 'id'));
        $this->assertSame([true, false], array_column($agreements->getList(), 'required'));
        $this->assertSame(['3'], $agreements->getRequiredIds());
    }

    #[DataProvider('unavailableProvider')]
    public function testNothingIsListedWhenTermsAreUnavailable(bool $hasModule, bool $enabled): void
    {
        $agreements = $this->viewModel([$this->agreement(3)], $hasModule, $enabled);

        $this->assertSame([], $agreements->getList());
        $this->assertSame([], $agreements->getRequiredIds());
    }

    /**
     * @return array<string, array{0: bool, 1: bool}>
     */
    public static function unavailableProvider(): array
    {
        return [
            'module not installed' => [false, true],
            'switched off for the store view' => [true, false],
        ];
    }

    public function testPlainTextIsEscapedAndKeepsItsLineBreaks(): void
    {
        $row = $this->viewModel([
            $this->agreement(3, isHtml: false, label: 'I <b>agree</b>', content: "One\n<script>x</script>"),
        ])->getList()[0];

        $this->assertFalse($row['is_html']);
        $this->assertSame('I &lt;b&gt;agree&lt;/b&gt;', $row['label']);
        $this->assertSame("One<br />\n&lt;script&gt;x&lt;/script&gt;", $row['content']);
    }

    public function testHtmlIsKept(): void
    {
        $row = $this->viewModel([
            $this->agreement(3, isHtml: true, label: 'I <b>agree</b>', content: '<h2>Terms</h2>'),
        ])->getList()[0];

        $this->assertTrue($row['is_html']);
        $this->assertSame('I <b>agree</b>', $row['label']);
        $this->assertSame('<h2>Terms</h2>', $row['content']);
    }

    #[DataProvider('heightProvider')]
    public function testOnlyACssLengthIsUsedAsHeight(?string $stored, string $expected): void
    {
        $row = $this->viewModel([$this->agreement(3, height: $stored)])->getList()[0];

        $this->assertSame($expected, $row['height']);
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function heightProvider(): array
    {
        return [
            'not set' => [null, ''],
            'pixels' => ['200px', '200px'],
            'decimal' => ['12.5em', '12.5em'],
            'no unit' => ['200', ''],
            'more than a length' => ['1px;color:red', ''],
        ];
    }

    private function agreement(
        int $id,
        int $mode = AgreementModeOptions::MODE_MANUAL,
        bool $isHtml = false,
        string $label = 'I agree',
        string $content = 'Terms',
        ?string $height = null
    ): AgreementInterface {
        $agreement = $this->createStub(AgreementInterface::class);
        $agreement->method('getAgreementId')->willReturn($id);
        // The database returns the mode as a string.
        $agreement->method('getMode')->willReturn((string) $mode);
        $agreement->method('getIsHtml')->willReturn($isHtml);
        $agreement->method('getCheckboxText')->willReturn($label);
        $agreement->method('getContent')->willReturn($content);
        $agreement->method('getContentHeight')->willReturn($height);

        return $agreement;
    }

    /**
     * @param list<AgreementInterface> $rows
     */
    private function viewModel(array $rows, bool $hasModule = true, bool $enabled = true): Agreements
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => $hasModule && $name === 'Magento_CheckoutAgreements'
        );
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope): bool => $enabled
                && $path === 'checkout/options/enable_agreements'
                && $scope === ScopeInterface::SCOPE_STORE
        );

        $criteria = $this->createStub(SearchCriteriaInterface::class);
        $filter = $this->createStub(ActiveStoreAgreementsFilter::class);
        $filter->method('buildSearchCriteria')->willReturn($criteria);
        $list = $this->createStub(CheckoutAgreementsListInterface::class);
        $list->method('getList')->willReturnCallback(
            static fn (SearchCriteriaInterface $given): array => $given === $criteria ? $rows : []
        );
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [ActiveStoreAgreementsFilter::class, $filter],
            [CheckoutAgreementsListInterface::class, $list],
        ]);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(
            static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES)
        );

        return new Agreements($moduleList, $objectManager, $scopeConfig, $escaper);
    }
}
