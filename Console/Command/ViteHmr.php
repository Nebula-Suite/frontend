<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Console\Command;

use Nebula\StorefrontCore\Model\Dev\ViteHmr as ViteHmrService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Toggle the Vite HMR dev server for the Nebula Storefront theme.
 *
 *   bin/magento nebula:storefront:vite-hmr --enable [--origin=http://localhost:5173]
 *   bin/magento nebula:storefront:vite-hmr --disable
 *   bin/magento nebula:storefront:vite-hmr --show
 *
 * When enabled (developer mode only), the theme serves its ES-module assets from
 * the running Vite dev server instead of the built hashed files, and a dev-only
 * CSP relaxation admits the dev server origin + HMR socket.
 */
class ViteHmr extends Command
{
    public function __construct(
        private readonly ViteHmrService $hmr,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:storefront:vite-hmr')
            ->setDescription('Toggle the Vite HMR dev server for the Nebula Storefront theme (developer mode only).')
            ->addOption('enable', null, InputOption::VALUE_NONE, 'Serve theme assets from the Vite dev server.')
            ->addOption('disable', null, InputOption::VALUE_NONE, 'Serve the built (hashed) assets.')
            ->addOption('show', null, InputOption::VALUE_NONE, 'Show the current HMR state.')
            ->addOption('origin', null, InputOption::VALUE_REQUIRED, 'Dev server origin (default http://localhost:5173).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('enable')) {
            $this->hmr->enable($input->getOption('origin'));
            $output->writeln("<info>Nebula Storefront Vite HMR enabled</info> — serving from {$this->hmr->origin()} (developer mode only).");
            $output->writeln('Run <comment>npm run dev</comment> in the theme web/ dir, then reload the storefront.');

            return Command::SUCCESS;
        }

        if ($input->getOption('disable')) {
            $this->hmr->disable();
            $output->writeln('<info>Nebula Storefront Vite HMR disabled</info> — serving built assets. Run <comment>npm run build</comment>.');

            return Command::SUCCESS;
        }

        $state = $this->hmr->isEnabled() ? "enabled ({$this->hmr->origin()})" : 'disabled';
        $output->writeln("Nebula Storefront Vite HMR: <comment>{$state}</comment>");

        return Command::SUCCESS;
    }
}
