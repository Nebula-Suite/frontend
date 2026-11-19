<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Sitemap\Model\ResourceModel\Sitemap\CollectionFactory;
use Magento\Sitemap\Model\Sitemap;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Regenerates sitemap files from the CLI, the way the admin Generate button and cron do.
 */
class GenerateCommand extends Command
{
    private const OPTION_STORE = 'store';

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly State $appState
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:sitemap:generate')
            ->setDescription('Generate the XML sitemap files (all sitemap records, or one store view)')
            ->addOption(
                self::OPTION_STORE,
                's',
                InputOption::VALUE_REQUIRED,
                'Only the sitemap records of this store view (ID or code)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $collection = $this->collectionFactory->create();

        $store = $input->getOption(self::OPTION_STORE);
        if ($store !== null && $store !== '') {
            try {
                $storeId = (int) $this->storeManager->getStore($store)->getId();
            } catch (\Magento\Framework\Exception\NoSuchEntityException) {
                $output->writeln(sprintf('<error>Unknown store view "%s".</error>', $store));
                return Command::FAILURE;
            }
            $collection->addStoreFilter($storeId);
        }

        if ($collection->getSize() === 0) {
            $output->writeln('<comment>No sitemap records to generate.</comment>');
            return Command::SUCCESS;
        }

        $failed = 0;
        foreach ($collection as $sitemap) {
            $failed += $this->generate($sitemap, $output) ? 0 : 1;
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private function generate(Sitemap $sitemap, OutputInterface $output): bool
    {
        $label = $sitemap->getSitemapPath() . $sitemap->getSitemapFilename();
        try {
            // Frontend area: the crontab area leaves the emulated theme without a theme_dir (translation load fails).
            $this->appState->emulateAreaCode(Area::AREA_FRONTEND, function () use ($sitemap): void {
                $this->emulation->startEnvironmentEmulation((int) $sitemap->getStoreId(), Area::AREA_FRONTEND, true);
                try {
                    $sitemap->generateXml();
                } finally {
                    $this->emulation->stopEnvironmentEmulation();
                }
            });
        } catch (\Throwable $e) {
            $output->writeln(sprintf('<error>#%d %s: %s</error>', $sitemap->getId(), $label, $e->getMessage()));
            if ($output->isVerbose()) {
                $output->writeln($e->getTraceAsString());
            }
            return false;
        }

        $output->writeln(sprintf('Generated #%d %s (store %d)', $sitemap->getId(), $label, $sitemap->getStoreId()));
        return true;
    }
}
