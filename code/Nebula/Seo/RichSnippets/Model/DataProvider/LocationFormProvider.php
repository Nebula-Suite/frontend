<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\DataProvider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\Seo\Controller\Adminhtml\Location\AbstractLocation;
use Nebula\Seo\RichSnippets\Model\LocationData;
use Nebula\Seo\RichSnippets\Model\LocationFactory;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * Feeds the location form: the stored row with its opening hours spread over the per-day fields, or,
 * after a refused save, what was posted.
 */
class LocationFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly LocationFactory $locationFactory,
        private readonly LocationResource $resource,
        private readonly DataPersistorInterface $dataPersistor
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params `entityId` is the `location_id` request param, null for a new one
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $data = ['is_active' => '1', 'store_ids' => ['0'], 'sort_order' => '0'] + LocationData::hourFields(null);

        $id = (int) ($params['entityId'] ?? 0);
        if ($id > 0) {
            $location = $this->locationFactory->create();
            $this->resource->load($location, $id);
            if ($location->getId()) {
                $row = $location->getData();
                $data = LocationData::hourFields($row['opening_hours'] ?? null) + $row + $data;
                $data['store_ids'] = array_map('strval', (array) ($row['store_ids'] ?? [0]));
                foreach (['latitude', 'longitude'] as $field) {
                    // DECIMAL(10,7) reads back as "52.0907000"; show it as typed.
                    $value = (string) ($row[$field] ?? '');
                    $data[$field] = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
                }
                unset($data['opening_hours']);
            }
        }

        $posted = $this->dataPersistor->get(AbstractLocation::PERSISTOR_KEY);
        if (is_array($posted)) {
            $this->dataPersistor->clear(AbstractLocation::PERSISTOR_KEY);
            unset($posted['form_key'], $posted['location_id']);
            $data = $posted + $data;
        }

        return $data;
    }
}
