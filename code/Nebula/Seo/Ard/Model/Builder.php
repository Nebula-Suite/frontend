<?php

declare(strict_types=1);

namespace Nebula\Seo\Ard\Model;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\LlmsTxt\Controller\Router as LlmsTxtRouter;
use Nebula\Seo\RichSnippets\Model\Config as RichSnippetsConfig;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use Nebula\Seo\SitemapRobots\Api\IndexabilityResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\LinkProvider;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\SitemapLinks;

/**
 * The ard.json (Agentic Resource Discovery) manifest of the current store view: one entry that
 * describes the storefront inline, with its indexable top categories, sitemaps and llms.txt.
 */
class Builder
{
    /** Page cache tag of every store view's ard.json; Observer\CleanCache clears it. */
    public const CACHE_TAG = 'nebula_ard';

    /** An extension media type: ARD accepts any application/* type without registration. */
    public const ENTRY_TYPE = 'application/vnd.nebula.storefront+json';

    /** The ARD spec recommends two to five representative queries per entry. */
    private const MIN_QUERIES = 2;
    private const MAX_QUERIES = 5;

    private const MAX_CATEGORY_QUERIES = 3;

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
     * The manifest as pretty printed JSON, ending in a newline.
     */
    public function build(): string
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $storeId = (int) $store->getId();
        $baseUrl = (string) $store->getBaseUrl();
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));

        $name = self::inline($this->storeIdentity->getName());
        if ($name === '') {
            $name = $host;
        }

        $description = $this->config->getLlmsTxtSummary($storeId);
        if ($description === '') {
            $description = $this->richSnippetsConfig->getOrganizationDescription();
        }
        $description = self::inline($description);

        $categories = $this->categories($storeId);

        $data = [
            'name' => $name,
            'url' => $baseUrl,
            'locale' => (string) $this->scopeConfig->getValue(
                DirectoryHelper::XML_PATH_DEFAULT_LOCALE,
                ScopeInterface::SCOPE_STORE,
                $storeId
            ),
            'currency' => (string) $store->getDefaultCurrencyCode(),
            'categories' => $categories,
            'sitemaps' => array_values($this->sitemapLinks->forStore($storeId)),
        ];
        if ($this->config->isLlmsTxtEnabled($storeId)) {
            $data['llmsTxt'] = $baseUrl . LlmsTxtRouter::PATH;
        }

        $entry = [
            'identifier' => self::identifier($host, (string) $store->getCode()),
            'displayName' => $name,
            'type' => self::ENTRY_TYPE,
        ];
        if ($description !== '') {
            $entry['description'] = $description;
        }
        $entry['representativeQueries'] = $this->queries($storeId, $name, $categories);
        $entry['data'] = $data;

        return json_encode(
            ['entries' => [$entry]],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ) . "\n";
    }

    /**
     * urn:air:<publisher>:<name>:<kind>, with the shop's host as publisher and the store code as name.
     */
    private static function identifier(string $host, string $storeCode): string
    {
        $publisher = (string) preg_replace('/[^a-z0-9.-]/', '', $host);
        $code = rawurlencode($storeCode);

        return sprintf(
            'urn:air:%s:%s:storefront',
            $publisher !== '' ? $publisher : 'localhost',
            $code !== '' ? $code : 'default'
        );
    }

    /**
     * The configured queries, topped up from the store name and categories to the recommended minimum.
     *
     * @param list<array{name: string, url: string}> $categories
     * @return list<string>
     */
    private function queries(int $storeId, string $name, array $categories): array
    {
        $queries = $this->config->getArdQueries($storeId);
        if (count($queries) < self::MIN_QUERIES) {
            $generated = [(string) __('What does %1 sell?', $name)];
            foreach (array_slice($categories, 0, self::MAX_CATEGORY_QUERIES) as $category) {
                $generated[] = (string) __('%1 at %2', $category['name'], $name);
            }
            if (count($generated) < self::MIN_QUERIES) {
                $generated[] = (string) __('Where can I shop at %1 online?', $name);
            }
            $queries = array_values(array_unique([...$queries, ...$generated]));
        }

        return array_slice($queries, 0, self::MAX_QUERIES);
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function categories(int $storeId): array
    {
        $links = [];
        foreach ($this->linkProvider->getTopCategories() as $category) {
            $title = self::inline($category['name']);
            if (
                $title !== ''
                && preg_match('#^https?://#i', $category['url']) === 1
                && $this->indexabilityResolver->isIndexable(
                    IndexabilityResolverInterface::ENTITY_CATEGORY,
                    $category['id'],
                    $storeId
                )
            ) {
                $links[] = ['name' => $title, 'url' => $category['url']];
            }
        }

        return $links;
    }

    /**
     * One line of plain text: tags removed, whitespace collapsed.
     */
    private static function inline(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    }
}
