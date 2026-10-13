<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Log;

use Magento\Framework\App\ResourceConnection;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog;

/** Writes one log row. `created_at` is left to the database clock. */
class Recorder
{
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param array{consent_id: string, categories: string, schema_version: int, policy_version: int} $entry
     */
    public function record(array $entry, int $storeId): void
    {
        $connection = $this->resource->getConnection();
        $connection->insert(
            $this->resource->getTableName(ConsentLog::TABLE),
            $entry + ['store_id' => $storeId]
        );
    }
}
