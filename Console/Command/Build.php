<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\GeneratedFileStore;
use Nebula\LayoutStrip\Model\ModuleLayoutStripperFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates the stripped module layout files for qualifying themes ahead of the first request.
 *
 * Run it as a deploy step wherever the generated directory is read only at runtime.
 */
class Build extends Command
{
    private const ARGUMENT_THEME = 'theme';
    private const OPTION_PRUNE = 'prune';

    /**
     * @param FrontendThemeList $themeList
     * @param ModuleLayoutStripperFactory $stripperFactory Creates the configured base files collector
     * @param GeneratedFileStore $store
     */
    public function __construct(
        private readonly FrontendThemeList $themeList,
        private readonly ModuleLayoutStripperFactory $stripperFactory,
        private readonly GeneratedFileStore $store
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:build')
            ->setDescription('Generate stripped module layout files for qualifying storefront themes')
            ->addArgument(self::ARGUMENT_THEME, InputArgument::OPTIONAL, 'Theme code, for example Nebula/Storefront')
            ->addOption(
                self::OPTION_PRUNE,
                null,
                InputOption::VALUE_NONE,
                'Remove generated files this build no longer references (of the named theme only, when given)'
            );
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $requested = $input->getArgument(self::ARGUMENT_THEME);
        $themes = $this->themeList->getThemes();

        if (is_string($requested) && $requested !== '') {
            if (!isset($themes[$requested])) {
                $output->writeln(sprintf('<error>Unknown frontend theme %s</error>', $requested));
                return Command::FAILURE;
            }
            if (!$themes[$requested]['qualifies']) {
                $output->writeln(sprintf('<error>Theme %s does not qualify for the layout strip</error>', $requested));
                return Command::FAILURE;
            }
            $themes = [$requested => $themes[$requested]];
        }

        $stripper = $this->stripperFactory->create();
        $built = 0;
        foreach ($themes as $code => $entry) {
            if (!$entry['qualifies']) {
                continue;
            }
            $count = count($stripper->getFiles($entry['theme'], '*.xml'));
            $output->writeln(sprintf('%s: %d module layout files', $code, $count));
            $built++;
        }
        if ($built === 0) {
            $output->writeln('No qualifying frontend themes.');
        }

        $fallbacks = $stripper->getFallbacks();
        if ($fallbacks !== []) {
            foreach ($fallbacks as $key => $message) {
                $output->writeln(sprintf('<error>%s not generated: %s</error>', $key, $message));
            }
            return Command::FAILURE;
        }

        if ($input->getOption(self::OPTION_PRUNE)) {
            $theme = is_string($requested) && $requested !== '' ? $requested : null;
            $output->writeln(sprintf('Pruned %d unreferenced hash directories', $this->store->prune($theme)));
        }

        return Command::SUCCESS;
    }
}
