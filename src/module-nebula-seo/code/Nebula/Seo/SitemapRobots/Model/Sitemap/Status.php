<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Sitemap;

use Magento\Framework\App\ResourceConnection;

/**
 * What the last generation of a sitemap record did, for the grid. One row per sitemap, upserted.
 */
class Status
{
    public const TABLE = 'nebula_sitemap_robots_status';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function recordSuccess(int $sitemapId, int $urlCount, bool $hreflang): void
    {
        $this->upsert(
            [
                'sitemap_id' => $sitemapId,
                'url_count' => $urlCount,
                'hreflang_enabled' => (int) $hreflang,
                'generated_at' => gmdate('Y-m-d H:i:s'),
                'last_error' => null,
            ],
            ['url_count', 'hreflang_enabled', 'generated_at', 'last_error']
        );
    }

    /**
     * A failed run keeps the counts of the last good file, since that file is still what is served.
     */
    public function recordError(int $sitemapId, string $message): void
    {
        $this->upsert(
            ['sitemap_id' => $sitemapId, 'last_error' => mb_substr($message, 0, 1000)],
            ['last_error']
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param string[] $update
     */
    private function upsert(array $row, array $update): void
    {
        if ($row['sitemap_id'] <= 0) {
            return;
        }
        $connection = $this->resource->getConnection();
        $connection->insertOnDuplicate($this->resource->getTableName(self::TABLE), $row, $update);
    }
}
