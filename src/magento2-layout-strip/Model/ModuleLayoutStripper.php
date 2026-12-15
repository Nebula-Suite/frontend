<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use Magento\Framework\App\Area;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\File\Factory as FileFactory;
use Psr\Log\LoggerInterface;

/**
 * Collector decorator that swaps module layout files for stripped copies on our storefront themes.
 *
 * Sits on the base module layout chain only; theme and override files reach the layout untouched.
 */
class ModuleLayoutStripper implements CollectorInterface
{
    /** Bump when the strip output changes, so existing generated files are superseded. */
    public const STRIPPER_VERSION = '1';

    /** @var array<string, ElementIndex> */
    private array $indexes = [];

    /** @var array<string, string> Source files served unstripped because their copy could not be written */
    private array $fallbacks = [];

    /**
     * @param CollectorInterface $subject Base module layout files
     * @param CollectorInterface $pageLayoutFiles Base module page layout files, indexed for their containers
     * @param StorefrontThemeMatcher $themeMatcher
     * @param StripRules $rules
     * @param LayoutXmlStripper $stripper
     * @param GeneratedFileStore $store
     * @param FileFactory $fileFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CollectorInterface $subject,
        private readonly CollectorInterface $pageLayoutFiles,
        private readonly StorefrontThemeMatcher $themeMatcher,
        private readonly StripRules $rules,
        private readonly LayoutXmlStripper $stripper,
        private readonly GeneratedFileStore $store,
        private readonly FileFactory $fileFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Retrieve module layout files, stripped when the theme qualifies.
     *
     * @param ThemeInterface $theme
     * @param string $filePath
     * @return File[]
     */
    public function getFiles(ThemeInterface $theme, $filePath)
    {
        $files = $this->subject->getFiles($theme, $filePath);
        if ($theme->getArea() !== Area::AREA_FRONTEND || !$this->themeMatcher->matches($theme)) {
            return $files;
        }

        $result = [];
        foreach ($files as $file) {
            $result[] = $this->stripFile($theme, $file);
        }

        return $result;
    }

    /**
     * @param ThemeInterface $theme
     * @param File $file
     * @return File
     */
    private function stripFile(ThemeInterface $theme, File $file): File
    {
        $module = (string) $file->getModule();
        $name = $file->getName();
        $themes = $this->themeMatcher->getLineage($theme);
        if ($this->rules->isExcluded($module, $name, $themes)) {
            return $file;
        }
        $source = @file_get_contents($file->getFilename());
        if ($source === false) {
            return $file;
        }

        $hash = sha1(
            $source . $this->rules->fingerprint($module, $name, $themes) . self::themeKey($theme)
            . self::STRIPPER_VERSION
        );
        try {
            $path = $this->store->obtain(
                self::themeKey($theme),
                $module,
                $hash,
                $name,
                fn (): string => $this->generate($theme, $source, $module, $name, $themes)
            );
        } catch (FileSystemException $e) {
            $this->reportFallback(self::themeKey($theme) . '/' . $module . '/' . $name, $e);
            return $file;
        }

        // The identifier of a base file starts with "base"; File::isBase() cannot tell them apart.
        $isBase = str_starts_with($file->getFileIdentifier(), 'base');

        return $this->fileFactory->create($path, $module, null, $isBase);
    }

    /**
     * Files served unstripped since this instance was created, keyed by theme, module and file name.
     *
     * @return array<string, string> Error message per file
     */
    public function getFallbacks(): array
    {
        return $this->fallbacks;
    }

    /**
     * A read only deploy without a prior build must still render, so the page gets the source file.
     *
     * @param string $key
     * @param FileSystemException $e
     * @return void
     */
    private function reportFallback(string $key, FileSystemException $e): void
    {
        if (isset($this->fallbacks[$key])) {
            return;
        }
        $this->fallbacks[$key] = $e->getMessage();
        $this->logger->critical(
            sprintf(
                'Layout strip: serving %s unstripped, the generated copy cannot be written. '
                . 'Run bin/magento nebula:layout-strip:build during deploy. %s',
                $key,
                $e->getMessage()
            )
        );
    }

    /**
     * @param ThemeInterface $theme
     * @param string $source
     * @param string $module
     * @param string $name
     * @param list<string> $themes Lineage of the theme's codes
     * @return string
     */
    private function generate(ThemeInterface $theme, string $source, string $module, string $name, array $themes): string
    {
        $document = $this->stripper->load($source);
        if ($document === null) {
            return $source;
        }
        if ($this->rules->getMode($module, $themes) === StripRules::MODE_ASSETS_ONLY) {
            $this->stripper->stripAssets($document);

            return (string) $document->saveXML();
        }
        $this->stripper->stripDocument(
            $document,
            $this->rules->getKeptBlocks($module, $name, $themes),
            $this->getIndex($theme),
            $this->rules->getShellAttributeBlocks($module, $name, $themes)
        );
        $strategy = $this->rules->getStrategy($module, $name);
        if ($strategy !== null) {
            $document = $strategy->apply($document);
        }

        return (string) $document->saveXML();
    }

    /**
     * Declarations across the original module layout and page layout files of a theme.
     *
     * @param ThemeInterface $theme
     * @return ElementIndex
     */
    private function getIndex(ThemeInterface $theme): ElementIndex
    {
        $key = self::themeKey($theme);
        if (!isset($this->indexes[$key])) {
            $files = array_merge(
                $this->subject->getFiles($theme, '*.xml'),
                $this->pageLayoutFiles->getFiles($theme, '*.xml')
            );
            $this->indexes[$key] = ElementIndex::fromXml(
                self::readAll($files),
                $this->rules->getAllKeptBlocks($this->themeMatcher->getLineage($theme))
            );
        }

        return $this->indexes[$key];
    }

    /**
     * @param File[] $files
     * @return \Generator<int, string>
     */
    private static function readAll(array $files): \Generator
    {
        foreach ($files as $file) {
            $xml = @file_get_contents($file->getFilename());
            if (is_string($xml)) {
                yield $xml;
            }
        }
    }

    /**
     * @param ThemeInterface $theme
     * @return string
     */
    private static function themeKey(ThemeInterface $theme): string
    {
        $code = (string) $theme->getCode();

        return $code !== '' ? $code : (string) $theme->getFullPath();
    }
}
