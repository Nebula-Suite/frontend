<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * B2B company lookups for the review request, read from Nebula B2B Core's tables when they exist.
 * No class dependency on that module: without it every customer is a plain consumer. B2B Core has
 * no public API for a company's admins or members, hence the direct reads.
 */
class CompanyMembers
{
    private const USER_TABLE = 'nebula_b2b_company_user';
    private const COMPANY_TABLE = 'nebula_b2b_company';

    private ?bool $available = null;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param int $customerId
     * @return int|null the company of an active member, or null
     */
    public function companyOf(int $customerId): ?int
    {
        if (!$this->isAvailable()) {
            return null;
        }
        $connection = $this->resource->getConnection();
        $companyId = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::USER_TABLE), ['company_id'])
                ->where('customer_id = ?', $customerId)
                ->where('status = ?', 'active')
        );

        return $companyId === false ? null : (int) $companyId;
    }

    /**
     * @param int $companyId
     * @return string|null the company's name, or null when it has none or B2B Core is absent
     */
    public function companyName(int $companyId): ?string
    {
        if (!$this->isAvailable()) {
            return null;
        }
        $connection = $this->resource->getConnection();
        $name = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::COMPANY_TABLE), ['name'])
                ->where('entity_id = ?', $companyId)
        );
        $name = $name === false ? '' : trim((string) $name);

        return $name === '' ? null : $name;
    }

    /**
     * @param int $companyId
     * @return list<int> every active member, admins included
     */
    public function memberIds(int $companyId): array
    {
        return $this->select($companyId, false);
    }

    /**
     * @param int $companyId
     * @return array<string, string> email => full name of each active company admin
     */
    public function admins(int $companyId): array
    {
        $ids = $this->select($companyId, true);
        if ($ids === []) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('customer_entity'), ['email', 'firstname', 'lastname'])
                ->where('entity_id IN (?)', $ids)
        );
        $admins = [];
        foreach ($rows as $row) {
            $admins[(string) $row['email']] = trim($row['firstname'] . ' ' . $row['lastname']);
        }

        return $admins;
    }

    /**
     * @param int $companyId
     * @param bool $adminsOnly
     * @return list<int>
     */
    private function select(int $companyId, bool $adminsOnly): array
    {
        if (!$this->isAvailable()) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::USER_TABLE), ['customer_id'])
            ->where('company_id = ?', $companyId)
            ->where('status = ?', 'active');
        if ($adminsOnly) {
            $select->where('is_admin = ?', 1);
        }

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * @return bool
     */
    private function isAvailable(): bool
    {
        return $this->available ??= $this->resource->getConnection()
            ->isTableExists($this->resource->getTableName(self::USER_TABLE));
    }
}
