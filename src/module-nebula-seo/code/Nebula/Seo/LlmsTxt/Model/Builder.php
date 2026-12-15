<?php

declare(strict_types=1);

namespace Nebula\Seo\LlmsTxt\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\Config as RichSnippetsConfig;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\LinkProvider;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\SitemapLinks;

/**
 * The llms.txt of the current store view, in the llmstxt.org format: the store name as the only H1,
 * a one line summary, then link lists. Only absolute links to indexable pages are listed.
 */
class Builder
{
    /** Page cache tag of every store view's llms.txt; Observer\CleanCache clears it. */
    public const CACHE_TAG = 'nebula_llms_txt';

    /** Magento_Contact's "Enable Contact Us"; a missing path counts as off. */
    private const XML_PATH_CONTACT_ENABLED = 'contact/contact/enabled';

    public function __construct(
        private readonly Config $config,
        private readonly RichSnippetsConfig $richSnippetsConfig,
        private readonly StoreIdentity $storeIdentity,
        private readonly LinkProvider $linkProvider,
        private readonly SitemapLinks $sitemapLinks,
        private readonly IndexabilityResolverInterface $indexabilityResolver,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The file's markdown, ending in a newline.
     */
    public function build(): string
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $storeId = (int) $store->getId();

        $name = self::inline($this->storeIdentity->getName());
        $lines = ['# ' . ($name !== '' ? $name : (string) parse_url((string) $store->getBaseUrl(), PHP_URL_HOST))];

        $summary = $this->config->getLlmsTxtSummary($storeId);
        if ($summary === '') {
            $summary = $this->richSnippetsConfig->getOrganizationDescription();
        }
        $summary = self::inline($summary);
        if ($summary !== '') {
            $lines[] = '';
            $lines[] = '> ' . $summary;
        }

        [$chosen, $other] = $this->pages($storeId);
        $sections = [
            (string) __('Categories') => $this->categories($storeId),
            (string) __('Store Information') => [...$chosen, ...$this->contact($store)],
            (string) __('Sitemap') => array_map(
                static fn (string $url): array => ['title' => basename((string) parse_url($url, PHP_URL_PATH)), 'url' => $url],
                $this->sitemapLinks->forStore($storeId)
            ),
            'Optional' => $other,
        ];

        foreach ($sections as $heading => $links) {
            $items = [];
            foreach ($links as $link) {
                $title = self::inline($link['title']);
                if ($title !== '' && preg_match('#^https?://#i', $link['url']) === 1) {
                    $url = str_replace([' ', ')'], ['%20', '%29'], $link['url']);
                    $items[] = '- [' . addcslashes($title, '\\[]') . '](' . $url . ')';
                }
            }
            if ($items !== []) {
                array_push($lines, '', '## ' . $heading, '', ...$items);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return list<array{title: string, url: string}>
     */
    private function categories(int $storeId): array
    {
        $links = [];
        foreach ($this->linkProvider->getTopCategories() as $category) {
            if (
                $this->indexabilityResolver->isIndexable(
                    IndexabilityResolverInterface::ENTITY_CATEGORY,
                    $category['id'],
                    $storeId
                )
            ) {
                $links[] = ['title' => $category['name'], 'url' => $category['url']];
            }
        }

        return $links;
    }

    /**
     * The indexable CMS pages split in two: the chosen ones in the configured order, and the rest.
     *
     * @return array{0: list<array{title: string, url: string}>, 1: list<array{title: string, url: string}>}
     */
    private function pages(int $storeId): array
    {
        $chosenOrder = array_flip($this->config->getLlmsTxtPages($storeId));
        $chosen = [];
        $other = [];
        foreach ($this->linkProvider->getPages() as $page) {
            if (
                !$this->indexabilityResolver->isIndexable(
                    IndexabilityResolverInterface::ENTITY_CMS_PAGE,
                    $page['id'],
                    $storeId
                )
            ) {
                continue;
            }
            $link = ['title' => $page['title'], 'url' => $page['url']];
            if (isset($chosenOrder[$page['identifier']])) {
                $chosen[$chosenOrder[$page['identifier']]] ??= $link;
            } else {
                $other[] = $link;
            }
        }
        ksort($chosen);

        return [array_values($chosen), $other];
    }

    /**
     * @return list<array{title: string, url: string}>
     */
    private function contact(Store $store): array
    {
        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_CONTACT_ENABLED, ScopeInterface::SCOPE_STORE, $store->getId())) {
            return [];
        }

        return [['title' => (string) __('Contact Us'), 'url' => (string) $store->getUrl('contact')]];
    }

    /**
     * One line of plain text: tags removed, whitespace collapsed.
     */
    private static function inline(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    }
}
