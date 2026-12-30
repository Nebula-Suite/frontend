<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\CheckoutAgreements\Api\CheckoutAgreementsListInterface;
use Magento\CheckoutAgreements\Model\AgreementModeOptions;
use Magento\CheckoutAgreements\Model\AgreementsProvider;
use Magento\CheckoutAgreements\Model\Api\SearchCriteria\ActiveStoreAgreementsFilter;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The active terms and conditions of the current store view, for the payment step.
 *
 * Magento_CheckoutAgreements refuses an order that lacks the id of a manual agreement. Its services
 * are resolved lazily, so this module keeps no hard dependency on it.
 */
class Agreements implements ArgumentInterface
{
    /** @var list<array{id: int, required: bool, is_html: bool, label: string, content: string, height: string}>|null */
    private ?array $list = null;

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Plain text agreements come back escaped; HTML ones as the merchant wrote them.
     *
     * @return list<array{id: int, required: bool, is_html: bool, label: string, content: string, height: string}>
     */
    public function getList(): array
    {
        return $this->list ??= $this->load();
    }

    /**
     * Ids the shopper has to tick, as the strings a checkbox value holds.
     *
     * @return list<string>
     */
    public function getRequiredIds(): array
    {
        $required = array_filter($this->getList(), static fn (array $row): bool => $row['required']);

        return array_values(array_map(static fn (array $row): string => (string) $row['id'], $required));
    }

    /**
     * @return list<array{id: int, required: bool, is_html: bool, label: string, content: string, height: string}>
     */
    private function load(): array
    {
        if (
            !$this->moduleList->has('Magento_CheckoutAgreements')
            || !$this->scopeConfig->isSetFlag(AgreementsProvider::PATH_ENABLED, ScopeInterface::SCOPE_STORE)
        ) {
            return [];
        }

        $criteria = $this->objectManager->get(ActiveStoreAgreementsFilter::class)->buildSearchCriteria();
        $list = [];
        foreach ($this->objectManager->get(CheckoutAgreementsListInterface::class)->getList($criteria) as $agreement) {
            $isHtml = (bool) $agreement->getIsHtml();
            $height = (string) $agreement->getContentHeight();
            $list[] = [
                'id' => (int) $agreement->getAgreementId(),
                'required' => (int) $agreement->getMode() === AgreementModeOptions::MODE_MANUAL,
                'is_html' => $isHtml,
                'label' => $this->toHtml((string) $agreement->getCheckboxText(), $isHtml),
                'content' => $this->toHtml((string) $agreement->getContent(), $isHtml),
                'height' => preg_match('/^\d+(\.\d+)?(px|r?em|ex|pt|pc|cm|mm|in|vh)$/', $height) ? $height : '',
            ];
        }

        return $list;
    }

    private function toHtml(string $text, bool $isHtml): string
    {
        return $isHtml ? $text : nl2br((string) $this->escaper->escapeHtml($text));
    }
}
