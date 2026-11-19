<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Phrase;
use Nebula\Seo\RichSnippets\Model\LocationData;
use Nebula\Seo\RichSnippets\Model\LocationFactory;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * Saves a location through LocationData::validate(). A location with any invalid value is refused with
 * a message per problem and the form opens again with what was typed; nothing is dropped silently.
 */
class Save extends AbstractLocation implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly LocationFactory $locationFactory,
        private readonly LocationResource $resource,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getPostValue();
        if (!is_array($post) || $post === []) {
            return $redirect->setPath('*/*/index');
        }

        $id = (int) $this->getRequest()->getParam(self::ID_PARAM);
        $location = $this->locationFactory->create();
        if ($id > 0) {
            $this->resource->load($location, $id);
            if (!$location->getId()) {
                $this->messageManager->addErrorMessage(__('This location no longer exists.'));

                return $redirect->setPath('*/*/index');
            }
        }
        $back = $id > 0 ? ['*/*/edit', [self::ID_PARAM => $id]] : ['*/*/new', []];

        [$row, $errors] = LocationData::validate($post);
        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->messageManager->addErrorMessage($this->message($error));
            }
            $this->dataPersistor->set(self::PERSISTOR_KEY, $post);

            return $redirect->setPath(...$back);
        }

        try {
            $location->addData($row);
            $this->resource->save($location);
            $this->dataPersistor->clear(self::PERSISTOR_KEY);
            $this->messageManager->addSuccessMessage(__('You saved the location.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->dataPersistor->set(self::PERSISTOR_KEY, $post);

            return $redirect->setPath(...$back);
        }

        if ($this->getRequest()->getParam('back')) {
            return $redirect->setPath('*/*/edit', [self::ID_PARAM => (int) $location->getId()]);
        }

        return $redirect->setPath('*/*/index');
    }

    /**
     * What is wrong with one field, for an error key from LocationData::validate().
     */
    private function message(string $error): Phrase
    {
        if ($error === 'geo') {
            return __('Enter both the latitude and the longitude, or neither.');
        }
        if (str_starts_with($error, 'hours_')) {
            $days = [
                'Mo' => __('Monday'),
                'Tu' => __('Tuesday'),
                'We' => __('Wednesday'),
                'Th' => __('Thursday'),
                'Fr' => __('Friday'),
                'Sa' => __('Saturday'),
                'Su' => __('Sunday'),
            ];
            $day = ucfirst(substr($error, 6));

            return __(
                'Opening hours on %1: enter both times as HH:MM, closing after opening, or leave both empty.',
                $days[$day] ?? $day
            );
        }
        $labels = [
            'name' => __('Name'),
            'street' => __('Street and number'),
            'city' => __('City'),
            'country_id' => __('Country'),
            'business_type' => __('Business type'),
            'telephone' => __('Phone'),
            'email' => __('E-mail'),
            'latitude' => __('Latitude'),
            'longitude' => __('Longitude'),
        ];
        $label = $labels[$error] ?? $error;
        if (in_array($error, LocationData::REQUIRED, true)) {
            return __('%1 is required and must be valid.', $label);
        }

        return __('%1 is not valid.', $label);
    }
}
