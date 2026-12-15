<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Plugin;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Builder;
use Magento\Backend\Model\Menu\Builder\Command\Update;
use Magento\Framework\Module\ModuleListInterface;

/**
 * menu.xml parents the Stores entries to Magento's Stores > Settings, which Nebula_Menu removes
 * (the Builder skips children of a removed parent). While Nebula_Menu is present the entries move
 * to its replacement container; naming that container in menu.xml would make the Builder throw
 * where Nebula_Menu is missing or disabled.
 */
class MenuParent
{
    public const NEBULA_PARENT = 'Nebula_Menu::stores_settings';

    /**
     * @param ModuleListInterface $moduleList
     * @param string[] $itemIds Menu item ids to move.
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly array $itemIds = []
    ) {
    }

    /**
     * @param Builder $subject
     * @param Menu $menu
     * @return null
     */
    public function beforeGetResult(Builder $subject, Menu $menu)
    {
        if (!$this->moduleList->has('Nebula_Menu')) {
            return null;
        }
        foreach ($this->itemIds as $id) {
            $subject->processCommand(new Update(['id' => $id, 'parent' => self::NEBULA_PARENT]));
        }

        return null;
    }
}
