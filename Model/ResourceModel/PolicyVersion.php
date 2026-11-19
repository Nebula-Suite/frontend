<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class PolicyVersion extends AbstractDb
{
    public const TABLE = 'nebula_consent_policy';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'policy_id');
    }

    /**
     * The newest published version of a store view.
     *
     * @param int $storeId
     * @return array{policy_version: int, content_hash: string}|null
     */
    public function getLatest(int $storeId): ?array
    {
        $connection = $this->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->getMainTable(), ['policy_version', 'content_hash'])
                ->where('store_id = ?', $storeId)
                ->order('policy_version DESC')
                ->limit(1)
        );

        return $row ? ['policy_version' => (int) $row['policy_version'], 'content_hash' => (string) $row['content_hash']] : null;
    }

    /**
     * @param int $storeId
     * @param int $version
     * @param string $hash
     * @param string $notice
     * @param string $content JSON snapshot
     */
    public function addVersion(int $storeId, int $version, string $hash, string $notice, string $content): void
    {
        $this->getConnection()->insert($this->getMainTable(), [
            'store_id' => $storeId,
            'policy_version' => $version,
            'content_hash' => $hash,
            'notice' => $notice,
            'content' => $content,
        ]);
    }

    /**
     * Runs the callback in one transaction on the connection that Magento's config writer shares,
     * so a history row and the version pointer are saved together or not at all.
     *
     * @param callable(): void $work
     * @throws \Throwable the callback's failure, after the rollback
     */
    public function atomic(callable $work): void
    {
        $connection = $this->getConnection();
        $connection->beginTransaction();
        try {
            $work();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
