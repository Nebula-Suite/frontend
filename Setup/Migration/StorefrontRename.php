<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Setup\Migration;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;

/**
 * Moves stored data from the nft module names onto the storefront names (nebula-frontend#175).
 *
 * Magento sees a renamed module as a new one, so anything the database holds under the old
 * names silently stops working: configuration reverts to defaults, admin roles lose their
 * Nebula resources, and attributes or widgets that name an old class fail to load.
 * Every step is idempotent; a second run finds nothing to move.
 */
class StorefrontRename
{
    private const NEW_CONFIG_SECTION = 'nebula_storefront';

    /**
     * Columns that can hold a class or module name, keyed by table, with the primary key first.
     *
     * @var array<string, list<string>>
     */
    private const CLASS_NAME_COLUMNS = [
        'eav_attribute' => ['attribute_id', 'source_model', 'backend_model', 'frontend_model'],
        'catalog_eav_attribute' => ['attribute_id', 'frontend_input_renderer'],
        'widget_instance' => ['instance_id', 'instance_type', 'widget_parameters'],
        'cms_page' => ['page_id', 'content', 'layout_update_xml', 'custom_layout_update_xml'],
        'cms_block' => ['block_id', 'content'],
        'layout_update' => ['layout_update_id', 'xml'],
    ];

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Run every step.
     *
     * @return void
     */
    public function migrate(): void
    {
        $this->moveConfig();
        $this->renameAclResources();
        $this->rewriteStoredNames();
        $this->removeOldModuleRows();
    }

    /**
     * Copy nebula_nft/* to nebula_storefront/* at every scope, then drop the old rows.
     *
     * A value already stored under the new path wins, since it was written after the rename.
     *
     * @return int Number of old rows found.
     */
    public function moveConfig(): int
    {
        $connection = $this->connection();
        $table = $this->resource->getTableName('core_config_data');
        $oldPrefix = LegacyNames::CONFIG_SECTION . '/';

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['scope', 'scope_id', 'path', 'value'])
                ->where('path LIKE ?', $this->likePrefix($oldPrefix))
        );
        if (!$rows) {
            return 0;
        }

        $moved = array_map(
            static fn (array $row): array => [
                'scope' => $row['scope'],
                'scope_id' => (int) $row['scope_id'],
                'path' => self::NEW_CONFIG_SECTION . '/' . substr((string) $row['path'], strlen($oldPrefix)),
                'value' => $row['value'],
            ],
            $rows
        );
        // Updating only path, part of the unique key, makes a clash a no-op, so the stored new value stays.
        $connection->insertOnDuplicate($table, $moved, ['path']);
        $connection->delete($table, ['path LIKE ?' => $this->likePrefix($oldPrefix)]);

        return count($rows);
    }

    /**
     * Point admin role rules at the renamed ACL resources.
     *
     * An old rule whose role already has a rule for the new name is dropped, so the
     * new rule wins and each role keeps one rule per resource.
     *
     * @return int Number of rules renamed.
     */
    public function renameAclResources(): int
    {
        $connection = $this->connection();
        $table = $this->resource->getTableName('authorization_rule');
        $count = 0;

        foreach (LegacyNames::MODULES as $old => $new) {
            $this->dropShadowedAclRules($table, $old, $new);
            $count += $connection->update(
                $table,
                ['resource_id' => new Expression(
                    $connection->quoteInto('CONCAT(?, SUBSTRING(resource_id, ' . (strlen($old) + 1) . '))', $new)
                )],
                ['resource_id LIKE ?' => $this->likePrefix($old . '::')]
            );
        }

        return $count;
    }

    /**
     * Delete old rules whose role already has a rule for the renamed resource.
     *
     * @param string $table authorization_rule table name.
     * @param string $old Old module name.
     * @param string $new New module name.
     * @return void
     */
    private function dropShadowedAclRules(string $table, string $old, string $new): void
    {
        $connection = $this->connection();
        $rules = $connection->fetchAll(
            $connection->select()->from($table, ['rule_id', 'role_id', 'resource_id'])
                ->where('resource_id LIKE ?', $this->likePrefix($old . '::'))
        );
        $shadowed = [];
        foreach ($rules as $rule) {
            $renamed = $new . substr((string) $rule['resource_id'], strlen($old));
            $existing = $connection->fetchOne(
                $connection->select()->from($table, 'rule_id')
                    ->where('role_id = ?', (int) $rule['role_id'])
                    ->where('resource_id = ?', $renamed)
                    ->limit(1)
            );
            if ($existing !== false) {
                $shadowed[] = (int) $rule['rule_id'];
            }
        }
        if ($shadowed !== []) {
            $connection->delete($table, ['rule_id IN (?)' => $shadowed]);
        }
    }

    /**
     * Rewrite old class and module names in the columns that store them.
     *
     * @return int Number of rows rewritten.
     */
    public function rewriteStoredNames(): int
    {
        $connection = $this->connection();
        $pairs = LegacyNames::textPairs();
        $count = 0;

        foreach (self::CLASS_NAME_COLUMNS as $tableName => $columns) {
            $table = $this->resource->getTableName($tableName);
            if (!$connection->isTableExists($table)) {
                continue;
            }
            $idColumn = array_shift($columns);
            $columns = array_values(array_filter(
                $columns,
                static fn (string $column): bool => $connection->tableColumnExists($table, $column)
            ));
            if (!$columns) {
                continue;
            }

            $select = $connection->select()->from($table, [$idColumn, ...$columns]);
            foreach ($columns as $column) {
                $select->orWhere("$column LIKE ?", '%Nft%');
            }

            foreach ($connection->fetchAll($select) as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    if ($row[$column] === null) {
                        continue;
                    }
                    $rewritten = strtr((string) $row[$column], $pairs);
                    if ($rewritten !== $row[$column]) {
                        $changes[$column] = $rewritten;
                    }
                }
                if ($changes) {
                    $connection->update($table, $changes, [$idColumn . ' = ?' => $row[$idColumn]]);
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Drop setup_module rows of the old module names, which no code answers to any more.
     *
     * @return int Number of rows removed.
     */
    public function removeOldModuleRows(): int
    {
        return $this->connection()->delete(
            $this->resource->getTableName('setup_module'),
            ['module IN (?)' => array_keys(LegacyNames::MODULES)]
        );
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    /**
     * LIKE pattern for a literal prefix; underscores in the prefix must not act as wildcards.
     *
     * @param string $prefix
     * @return string
     */
    private function likePrefix(string $prefix): string
    {
        return addcslashes($prefix, '%_\\') . '%';
    }
}
