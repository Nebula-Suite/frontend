<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Store\Model\ScopeInterface;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Block\Config\Form\Field;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\AiCrawlers;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\Presets;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\SitemapLinks;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\UrlCheck;

/**
 * The read-only robots.txt preview in Stores > Configuration > Nebula > Sitemap & Robots.
 *
 * Renders the file the configured website serves, from the same Presets the storefront plugin
 * uses, with every preset present and the disabled ones hidden, so the template's script can show
 * a toggle's effect before Save. Below it, a warning for each Sitemap URL that doesn't answer 200.
 */
class RobotsPreview extends Field
{
    private const TEMPLATE = 'Nebula_Seo::system/config/robots-preview.phtml';
    private const XML_CUSTOM_INSTRUCTIONS = 'design/search_engine_robots/custom_instructions';

    private ?int $websiteId = null;

    public function __construct(
        Context $context,
        AdminThemeStateInterface $themeState,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Config $config,
        private readonly Presets $presets,
        private readonly AiCrawlers $aiCrawlers,
        private readonly SitemapLinks $sitemapLinks,
        private readonly UrlCheck $urlCheck,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $themeState, $data, $secureRenderer);
        $this->setTemplate(self::TEMPLATE);
    }

    public function render(AbstractElement $element): string
    {
        // A preview has no value to inherit.
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }

    /**
     * The website whose file is shown: the one in the scope switcher, or the default website.
     */
    public function getWebsiteId(): int
    {
        if ($this->websiteId === null) {
            $website = $this->getRequest()->getParam('website');
            $store = $this->getRequest()->getParam('store');
            $this->websiteId = match (true) {
                $website !== null && $website !== '' => (int) $this->_storeManager->getWebsite($website)->getId(),
                $store !== null && $store !== '' => (int) $this->_storeManager->getStore($store)->getWebsiteId(),
                default => (int) $this->_storeManager->getDefaultStoreView()->getWebsiteId(),
            };
        }

        return $this->websiteId;
    }

    public function getWebsiteName(): string
    {
        return (string) $this->_storeManager->getWebsite($this->getWebsiteId())->getName();
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabledForWebsite($this->getWebsiteId());
    }

    /**
     * The core custom instructions, trimmed the way Presets::compose() trims them when enabled.
     */
    public function getBase(): string
    {
        $base = (string) $this->scopeConfig->getValue(
            self::XML_CUSTOM_INSTRUCTIONS,
            ScopeInterface::SCOPE_WEBSITE,
            $this->getWebsiteId()
        );

        return $this->isEnabled() ? rtrim($base) : $base;
    }

    /**
     * @return list<array{preset: string, enabled: bool, text: string}>
     */
    public function getSegments(): array
    {
        return $this->isEnabled() ? $this->presets->segments($this->getWebsiteId()) : [];
    }

    /**
     * What each AI crawler gets from the saved settings, for the per bot table.
     *
     * @return list<array{token: string, vendor: string, purpose: string, result: string}>
     */
    public function getBots(): array
    {
        if (!$this->isEnabled()) {
            return [];
        }
        $results = $this->presets->aiBotResults($this->getWebsiteId());

        return array_map(
            static fn (array $bot): array => [
                'token' => $bot['token'],
                'vendor' => $bot['vendor'],
                'purpose' => $bot['purpose'],
                'result' => $results[$bot['token']],
            ],
            $this->aiCrawlers->all()
        );
    }

    /**
     * @return list<array{url: string, problem: ?string}>
     */
    public function getSitemaps(): array
    {
        return array_map(
            fn (string $url): array => ['url' => $url, 'problem' => $this->urlCheck->problem($url)],
            $this->sitemapLinks->forWebsite($this->getWebsiteId())
        );
    }

    /**
     * The html id of a preset's toggle in this section, for the live preview script.
     */
    public function getToggleId(string $preset): string
    {
        return 'nebula_sitemap_robots_robots_txt_' . $preset;
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->_toHtml();
    }
}
