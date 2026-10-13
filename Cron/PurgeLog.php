<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Cron;

use Magento\Framework\App\ResourceConnection;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog;

/**
 * Deletes consent log rows past the retention window (nebula_cookie_consent/log/retention_days).
 * Runs whether or not the banner is on: rows written while it was on still age out.
 *
 * Deletes in batches by primary key, so a first run over a large backlog never holds one long lock.
 */
class PurgeLog
{
    public const BATCH = 5000;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config
    ) {
    }

    /** @return int rows deleted */
    public function execute(): int
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(ConsentLog::TABLE);
        $days = $this->config->getLogRetentionDays();
        $deleted = 0;
        do {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['log_id'])
                    // The database clock wrote created_at, so the database clock measures the age too.
                    ->where('created_at < DATE_SUB(NOW(), INTERVAL ? DAY)', $days)
                    ->order('log_id')
                    ->limit(self::BATCH)
            );
            if ($ids) {
                $deleted += $connection->delete($table, ['log_id IN (?)' => $ids]);
            }
        } while (count($ids) === self::BATCH);

        return $deleted;
    }
}
