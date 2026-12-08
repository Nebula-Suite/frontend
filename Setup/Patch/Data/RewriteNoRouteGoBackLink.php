<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Setup\Patch\Data;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\StorefrontCore\Setup\Migration\LegacyNames;

/**
 * Replace the inline back handler in stored CMS content with a data attribute.
 *
 * Magento's default no-route page links "Go back" with `onclick="history.go(-1); return false;"`.
 * The storefront CSP drops `unsafe-inline` for scripts, so the browser blocks the handler and the
 * link only jumps to the top. The theme's history-back script reads `data-history-back` instead.
 * Only the exact default handler is rewritten, so authored content is otherwise untouched.
 * Idempotent: a second run matches nothing.
 */
class RewriteNoRouteGoBackLink implements DataPatchInterface
{
    public const HANDLER = 'onclick="history.go(-1); return false;"';
    public const REPLACEMENT = 'data-history-back';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @return self
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        foreach (['cms_page', 'cms_block'] as $table) {
            $connection->update(
                $this->moduleDataSetup->getTable($table),
                ['content' => new Expression(sprintf(
                    'REPLACE(content, %s, %s)',
                    $connection->quote(self::HANDLER),
                    $connection->quote(self::REPLACEMENT)
                ))],
                ['content LIKE ?' => '%' . self::HANDLER . '%']
            );
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [LegacyNames::patchAlias(self::class)];
    }
}
