<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Addresses that opted out of review request emails, stored lowercased.
 */
class OptOut
{
    private const TABLE = 'nebula_review_optout';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param string $email
     * @return void
     */
    public function add(string $email): void
    {
        $this->resource->getConnection()->insertArray(
            $this->resource->getTableName(self::TABLE),
            ['email'],
            [[self::normalize($email)]],
            AdapterInterface::INSERT_IGNORE
        );
    }

    /**
     * @param list<string> $emails
     * @return list<string> the opted out ones, normalized
     */
    public function filterOptedOut(array $emails): array
    {
        if ($emails === []) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['email'])
            ->where('email IN (?)', array_map([self::class, 'normalize'], $emails));

        return $connection->fetchCol($select);
    }

    /**
     * @param string $email
     * @return string
     */
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
