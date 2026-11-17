<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Magento\Framework\View\File;
use Magento\Framework\View\File\CollectorInterface;
use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\ModuleLayoutStripperFactory;
use Nebula\LayoutStrip\Model\StorefrontThemeMatcher;
use Nebula\LayoutStrip\Model\StripRules;
use Nebula\LayoutStrip\Model\SurvivalReport;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reports, per module layout file, which blocks the strip drops and keeps, and which kept block
 * declarations no longer match the source.
 */
class Report extends Command
{
    private const ARGUMENT_MODULE = 'module';
    private const OPTION_THEME = 'theme';
    private const OPTION_JSON = 'json';

    /**
     * @param FrontendThemeList $themeList
     * @param CollectorInterface $sourceFiles The undecorated base module layout files
     * @param ModuleLayoutStripperFactory $stripperFactory Creates the configured base files collector
     * @param StripRules $rules
     * @param StorefrontThemeMatcher $themeMatcher Resolves the theme lineage for theme scoped rules
     */
    public function __construct(
        private readonly FrontendThemeList $themeList,
        private readonly CollectorInterface $sourceFiles,
        private readonly ModuleLayoutStripperFactory $stripperFactory,
        private readonly StripRules $rules,
        private readonly StorefrontThemeMatcher $themeMatcher
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:report')
            ->setDescription('Report which module layout blocks survive the strip')
            ->addArgument(self::ARGUMENT_MODULE, InputArgument::OPTIONAL, 'Module name, for example Magento_Catalog')
            ->addOption(self::OPTION_THEME, null, InputOption::VALUE_REQUIRED, 'Theme code; default every qualifying theme')
            ->addOption(self::OPTION_JSON, null, InputOption::VALUE_NONE, 'Print the report as JSON');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $module = (string) $input->getArgument(self::ARGUMENT_MODULE);
        $requested = (string) $input->getOption(self::OPTION_THEME);
        $themes = array_filter($this->themeList->getThemes(), static fn (array $entry): bool => $entry['qualifies']);

        if ($requested !== '') {
            if (!isset($themes[$requested])) {
                $output->writeln(sprintf('<error>Theme %s is unknown or does not qualify for the layout strip</error>', $requested));
                return Command::FAILURE;
            }
            $themes = [$requested => $themes[$requested]];
        }

        $report = new SurvivalReport();
        $stripper = $this->stripperFactory->create();
        foreach ($themes as $code => $entry) {
            $themeLineage = $this->themeMatcher->getLineage($entry['theme']);
            $sources = $this->sourceFiles->getFiles($entry['theme'], '*.xml');
            $generated = $stripper->getFiles($entry['theme'], '*.xml');
            foreach ($sources as $i => $source) {
                if ($module !== '' && $source->getModule() !== $module) {
                    continue;
                }
                $this->addFile($report, (string) $code, $source, $generated[$i] ?? null, $themeLineage);
            }
            foreach ($this->rules->getKeptBlockDeclarations($themeLineage) as $declaredModule => $files) {
                if ($module !== '' && $declaredModule !== $module) {
                    continue;
                }
                foreach ($files as $fileName => $declared) {
                    if (!$report->has((string) $code, $declaredModule, $fileName)) {
                        $report->addMissing((string) $code, $declaredModule, $fileName, $declared);
                    }
                }
            }
        }

        if ($input->getOption(self::OPTION_JSON)) {
            $output->write($report->toJson(), false, OutputInterface::OUTPUT_RAW);
            return Command::SUCCESS;
        }
        $this->renderTable($output, $report);

        return Command::SUCCESS;
    }

    /**
     * @param SurvivalReport $report
     * @param string $theme
     * @param File $source
     * @param File|null $generated The stripped counterpart, same position in the decorated collector
     * @param list<string> $themes Lineage of the theme's codes
     * @return void
     */
    private function addFile(SurvivalReport $report, string $theme, File $source, ?File $generated, array $themes): void
    {
        $module = (string) $source->getModule();
        $name = $source->getName();
        if ($this->rules->isExcluded($module, $name, $themes)) {
            $report->addExcluded($theme, $module, $name);
            return;
        }
        if ($generated === null || $generated->getModule() !== $source->getModule() || $generated->getName() !== $name) {
            return;
        }
        $sourceXml = @file_get_contents($source->getFilename());
        $generatedXml = @file_get_contents($generated->getFilename());
        if ($sourceXml === false || $generatedXml === false) {
            return;
        }
        $report->addStripped(
            $theme,
            $module,
            $name,
            $sourceXml,
            $generatedXml,
            $this->rules->getDeclaredKeptBlocks($module, $name, $themes)
        );
    }

    /**
     * @param OutputInterface $output
     * @param SurvivalReport $report
     * @return void
     */
    private function renderTable(OutputInterface $output, SurvivalReport $report): void
    {
        $data = $report->toArray();
        if ($data['themes'] === []) {
            $output->writeln('No qualifying frontend themes or no matching module files.');
            return;
        }
        foreach ($data['themes'] as $theme => $modules) {
            $output->writeln(sprintf('<info>%s</info>', $theme));
            $table = new Table($output);
            $table->setHeaders(['Module', 'File', 'Status', 'Dropped', 'Kept', 'Stale declarations']);
            foreach ($modules as $module => $files) {
                foreach ($files as $fileName => $entry) {
                    $table->addRow([
                        $module,
                        $fileName,
                        $entry['status'],
                        count($entry['dropped']),
                        implode("\n", $entry['kept']),
                        implode("\n", $entry['stale']),
                    ]);
                }
            }
            $table->render();
        }
    }
}
