<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Nebula\LayoutStrip\Model\GeneratedFileStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes the generated layout files; `cache:clean layout` leaves them in place by design.
 */
class Clear extends Command
{
    /**
     * @param GeneratedFileStore $store
     */
    public function __construct(
        private readonly GeneratedFileStore $store
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:clear')
            ->setDescription('Remove generated stripped layout files');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $removed = $this->store->clear();
        $output->writeln(sprintf('Removed %d generated files from %s', $removed, $this->store->getBaseDir()));
        $output->writeln('Clean the layout cache so pages pick up regenerated files.');

        return Command::SUCCESS;
    }
}
