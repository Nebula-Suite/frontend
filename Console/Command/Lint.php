<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\StorefrontThemeMatcher;
use Nebula\LayoutStrip\Model\StripLint;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks the strip rules modules declare, and exits non zero when one is broken.
 */
class Lint extends Command
{
    /**
     * @param ComponentRegistrarInterface $registrar
     * @param ModuleListInterface $moduleList
     * @param FrontendThemeList $themeList
     * @param StorefrontThemeMatcher $themeMatcher Resolves the theme lineage for theme scoped rules
     */
    public function __construct(
        private readonly ComponentRegistrarInterface $registrar,
        private readonly ModuleListInterface $moduleList,
        private readonly FrontendThemeList $themeList,
        private readonly StorefrontThemeMatcher $themeMatcher
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:lint')
            ->setDescription('Check the layout strip rules of the installed modules, for CI');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $enabled = array_flip($this->moduleList->getNames());
        $modules = array_intersect_key($this->registrar->getPaths(ComponentRegistrar::MODULE), $enabled);
        $themes = [];
        foreach ($this->themeList->getThemes() as $code => $entry) {
            if ($entry['qualifies']) {
                $themes[(string) $code] = $this->themeMatcher->getLineage($entry['theme']);
            }
        }
        $findings = (new StripLint($modules, [], $themes))->lint();
        foreach ($findings as $finding) {
            $output->writeln(sprintf('<error>[%s] %s</error>', $finding['check'], $finding['message']));
        }
        if ($findings === []) {
            $output->writeln('<info>Layout strip rules are clean.</info>');
            return Command::SUCCESS;
        }
        $output->writeln(sprintf('<error>%d finding(s)</error>', count($findings)));

        return Command::FAILURE;
    }
}
