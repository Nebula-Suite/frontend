<?php

declare(strict_types=1);

namespace Magento\Config\Model\ResourceModel\Config\Data;

// Magento generates this factory at runtime, so the rootless harness has no such class to mock.
if (!class_exists(CollectionFactory::class)) {
    /** Stand-in for the generated factory. */
    class CollectionFactory
    {
        /**
         * @param array<string, mixed> $data
         * @return Collection
         */
        public function create(array $data = []): Collection
        {
            throw new \LogicException('Stubbed in tests.');
        }
    }
}
