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
     * @param array<string, string|int|null> $entry A row from Payload::parse
     * @param int $storeId
     * @return void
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
