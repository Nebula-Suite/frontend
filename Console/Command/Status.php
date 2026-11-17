<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\GeneratedFileStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists frontend themes and whether the layout strip applies to them.
 */
class Status extends Command
{
    /**
     * @param FrontendThemeList $themeList
     * @param GeneratedFileStore $store
     */
    public function __construct(
        private readonly FrontendThemeList $themeList,
        private readonly GeneratedFileStore $store
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:status')
            ->setDescription('List frontend themes and whether the layout strip applies');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = new Table($output);
        $table->setHeaders(['Theme', 'Qualifies']);
        foreach ($this->themeList->getThemes() as $code => $entry) {
            $table->addRow([$code, $entry['qualifies'] ? 'yes' : 'no']);
        }
        $table->render();
        $output->writeln('Generated files: ' . $this->store->getBaseDir());

        return Command::SUCCESS;
    }
}
