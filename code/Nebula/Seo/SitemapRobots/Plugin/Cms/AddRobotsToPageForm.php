<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Cms;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\DataProvider\CmsPageProvider;

/**
 * Gives the CMS page form the stored robots value (#3). Nebula's page provider returns a fixed list
 * of fields, so without this the select always opened on "Use the default" and the next save of the
 * page wiped the value.
 */
class AddRobotsToPageForm
{
    private const COLUMN = 'nebula_robots';

    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * @param CmsPageProvider $subject
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function afterGetData(CmsPageProvider $subject, array $result): array
    {
        if (!isset($result['page_id'])) {
            return $result;
        }

        $connection = $this->resourceConnection->getConnection();
        $value = $connection->fetchOne(
            $connection->select()
                ->from($this->resourceConnection->getTableName('cms_page'), [self::COLUMN])
                ->where('page_id = ?', (int) $result['page_id'])
        );
        $result[self::COLUMN] = is_string($value) ? $value : '';

        return $result;
    }
}
