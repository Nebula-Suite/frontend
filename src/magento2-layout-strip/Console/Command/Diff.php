<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Console\Command;

use Magento\Framework\View\File;
use Magento\Framework\View\File\CollectorInterface;
use Nebula\LayoutStrip\Model\FrontendThemeList;
use Nebula\LayoutStrip\Model\ModuleLayoutStripperFactory;
use Nebula\LayoutStrip\Model\StripRules;
use Nebula\LayoutStrip\Model\XmlDiff;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the source of one module layout file against what the strip made of it.
 */
class Diff extends Command
{
    private const ARGUMENT_MODULE = 'module';
    private const ARGUMENT_FILE = 'file';
    private const OPTION_THEME = 'theme';

    /**
     * @param FrontendThemeList $themeList
     * @param CollectorInterface $sourceFiles The undecorated base module layout files
     * @param ModuleLayoutStripperFactory $stripperFactory Creates the configured base files collector
     * @param StripRules $rules
     * @param XmlDiff $diff
     */
    public function __construct(
        private readonly FrontendThemeList $themeList,
        private readonly CollectorInterface $sourceFiles,
        private readonly ModuleLayoutStripperFactory $stripperFactory,
        private readonly StripRules $rules,
        private readonly XmlDiff $diff
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('nebula:layout-strip:diff')
            ->setDescription('Show a module layout file against its stripped output')
            ->addArgument(self::ARGUMENT_MODULE, InputArgument::REQUIRED, 'Module name, for example Magento_Catalog')
            ->addArgument(self::ARGUMENT_FILE, InputArgument::REQUIRED, 'Layout file name, for example default.xml')
            ->addOption(self::OPTION_THEME, null, InputOption::VALUE_REQUIRED, 'Theme code; default every qualifying theme');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $module = (string) $input->getArgument(self::ARGUMENT_MODULE);
        $fileName = (string) $input->getArgument(self::ARGUMENT_FILE);
        $requested = (string) $input->getOption(self::OPTION_THEME);
        $themes = array_filter($this->themeList->getThemes(), static fn (array $entry): bool => $entry['qualifies']);

        if ($requested !== '') {
            if (!isset($themes[$requested])) {
                $output->writeln(sprintf('<error>Theme %s is unknown or does not qualify for the layout strip</error>', $requested));
                return Command::FAILURE;
            }
            $themes = [$requested => $themes[$requested]];
        }
        if ($themes === []) {
            $output->writeln('<error>No qualifying frontend themes</error>');
            return Command::FAILURE;
        }

        $stripper = $this->stripperFactory->create();
        $moduleKnown = false;
        $printed = false;
        foreach ($themes as $code => $entry) {
            $sources = $this->sourceFiles->getFiles($entry['theme'], '*.xml');
            $generated = $stripper->getFiles($entry['theme'], '*.xml');
            $matches = [];
            foreach ($sources as $i => $source) {
                if ($source->getModule() !== $module) {
                    continue;
                }
                $moduleKnown = true;
                if ($source->getName() === $fileName) {
                    $matches[] = [$source, $generated[$i] ?? null];
                }
            }
            foreach ($matches as $n => [$source, $counterpart]) {
                $printed = true;
                // base and frontend area copies of one file share module and name
                $label = count($matches) > 1 ? sprintf('%s (copy %d of %d)', $code, $n + 1, count($matches)) : (string) $code;
                $this->printFile($output, $label, $source, $counterpart);
            }
        }

        if (!$moduleKnown) {
            $output->writeln(sprintf('<error>Module %s has no layout files in the qualifying themes</error>', $module));
            return Command::FAILURE;
        }
        if (!$printed) {
            $output->writeln(sprintf('<error>Module %s has no layout file %s</error>', $module, $fileName));
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @param OutputInterface $output
     * @param string $theme
     * @param File $source
     * @param File|null $generated The stripped counterpart, same position in the decorated collector
     * @return void
     */
    private function printFile(OutputInterface $output, string $theme, File $source, ?File $generated): void
    {
        $module = (string) $source->getModule();
        $name = $source->getName();
        $output->writeln(sprintf('<info>%s: %s %s</info>', $theme, $module, $name));

        if ($this->rules->isExcluded($module, $name)) {
            $output->writeln('Excluded from the strip, the file passes through untouched.');
            return;
        }
        $sourceXml = @file_get_contents($source->getFilename());
        $generatedXml = $generated !== null && $generated->getModule() === $source->getModule() && $generated->getName() === $name
            ? @file_get_contents($generated->getFilename())
            : false;
        if ($sourceXml === false || $generatedXml === false) {
            $output->writeln('<error>No stripped output found for this file</error>');
            return;
        }

        $lines = $this->diff->diff($sourceXml, $generatedXml);
        if (!XmlDiff::hasChanges($lines)) {
            $output->writeln('The strip left this file unchanged.');
            return;
        }
        foreach ($lines as $line) {
            $text = OutputFormatter::escape($line);
            $output->writeln(match ($line[0]) {
                XmlDiff::REMOVED => '<fg=red>' . $text . '</>',
                XmlDiff::ADDED => '<fg=green>' . $text . '</>',
                default => $text,
            });
        }
    }
}
