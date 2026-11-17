<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Directory data for the checkout address form: the allowed-country options, the
 * store's default country, and each country's regions.
 */
class Directory implements ArgumentInterface
{
    public function __construct(
        private readonly DirectoryHelper $directoryHelper,
        private readonly CountryCollectionFactory $countryCollectionFactory
    ) {
    }

    /**
     * Allowed-country options for the current store (value/label pairs) for the
     * checkout/address country <select>.
     *
     * @return array<int,array{value:string,label:string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countryCollectionFactory->create()->loadByStore()->toOptionArray(false);
    }

    /**
     * The region field per country, from core's region data: whether the store requires a region
     * there (general/region/state_required), and the list to choose from. A country the store
     * requires a region for without a list takes free text; an optional country's list is only
     * offered when the store shows optional regions (general/region/display_all). A country
     * missing from the result has an optional free-text region.
     *
     * @return array<string, array{required: bool, regions: list<array{id: string, name: string}>}>
     */
    public function getRegions(): array
    {
        $data = $this->directoryHelper->getRegionData();
        $config = (array) ($data['config'] ?? []);
        unset($data['config']);
        $required = array_map('strval', (array) ($config['regions_required'] ?? []));
        $showAll = (bool) ($config['show_all_regions'] ?? false);

        $result = [];
        foreach ($required as $countryId) {
            $result[$countryId] = ['required' => true, 'regions' => []];
        }
        foreach ($data as $countryId => $regions) {
            $isRequired = in_array((string) $countryId, $required, true);
            if (!$isRequired && !$showAll) {
                continue;
            }
            $list = [];
            foreach ((array) $regions as $id => $region) {
                $list[] = ['id' => (string) $id, 'name' => (string) ($region['name'] ?? '')];
            }
            $result[(string) $countryId] = ['required' => $isRequired, 'regions' => $list];
        }

        return $result;
    }

    /** ISO2 default country code (general/country/default). */
    public function getDefaultCountry(): string
    {
        return (string) $this->directoryHelper->getDefaultCountry();
    }
}
