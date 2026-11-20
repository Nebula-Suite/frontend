<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Plugin;

use Magento\Backend\Model\Menu\Item;
use Magento\Framework\Module\ModuleListInterface;

/**
 * Magento's dependsOnModule on a menu item takes one module name, and the Stores entries need
 * two: Nebula_Menu for their parent and the module that draws their screen. menu.xml keeps the
 * parent's module, this plugin hides the entry while a further required module is missing.
 */
class MenuItemRequiredModules
{
    /**
     * @param ModuleListInterface $moduleList
     * @param array<string, string[]> $requiredModules Extra module names per menu item id.
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly array $requiredModules = []
    ) {
    }

    /**
     * @param Item $subject
     * @param bool $result
     * @return bool
     */
    public function afterIsDisabled(Item $subject, bool $result): bool
    {
        if ($result) {
            return true;
        }
        foreach ($this->requiredModules[$subject->getId()] ?? [] as $module) {
            if (!$this->moduleList->has($module)) {
                return true;
            }
        }

        return false;
    }
}
