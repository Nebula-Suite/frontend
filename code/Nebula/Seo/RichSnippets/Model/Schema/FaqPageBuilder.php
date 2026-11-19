<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Cms\Model\Page;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * FAQPage from the "FAQ" block editor components (view/adminhtml/component) on the current CMS page.
 * One node for all FAQ components on the page; nothing when the page has none.
 *
 * Reads the stored Nebula Content envelope itself ({"_nebula":"content","tree":[...]}), so it needs
 * no Nebula CMS class. Hidden components and questions are left out, as on the storefront.
 */
class FaqPageBuilder implements SchemaBuilderInterface
{
    public const LIST_TYPE = 'richsnippets-faq';
    public const ITEM_TYPE = 'richsnippets-faq-item';

    /** The HTML Google reads in an answer; everything else is stripped to its text. */
    public const ANSWER_TAGS = '<h1><h2><h3><h4><h5><h6><br><ol><ul><li><a><p><div><b><strong><i><em>';

    /**
     * @param Page $page the page the CMS page helper loaded for this request (shared instance)
     */
    public function __construct(
        private readonly Config $config,
        private readonly Page $page
    ) {
    }

    public function build(): ?array
    {
        if (!$this->config->isFaqEnabled() || !$this->page->getId()) {
            return null;
        }

        return self::fromContent((string) $this->page->getContent());
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fromContent(string $content): ?array
    {
        $decoded = json_decode($content, true);
        if (!is_array($decoded) || ($decoded['_nebula'] ?? null) !== 'content' || !is_array($decoded['tree'] ?? null)) {
            return null;
        }

        $questions = [];
        self::collect($decoded['tree'], false, $questions);
        if ($questions === []) {
            return null;
        }

        return ['@type' => 'FAQPage', 'mainEntity' => $questions];
    }

    /**
     * @param array<mixed> $nodes
     * @param list<array<string, mixed>> $questions
     */
    private static function collect(array $nodes, bool $inFaq, array &$questions): void
    {
        foreach ($nodes as $node) {
            if (!is_array($node) || ($node['is_visible'] ?? true) === false) {
                continue;
            }
            $type = $node['type'] ?? '';
            if ($inFaq && $type === self::ITEM_TYPE) {
                $question = self::question((array) ($node['data'] ?? []));
                if ($question !== null) {
                    $questions[] = $question;
                }
                continue;
            }
            if (is_array($node['children'] ?? null)) {
                self::collect($node['children'], $type === self::LIST_TYPE, $questions);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private static function question(array $data): ?array
    {
        $name = self::text((string) ($data['question'] ?? ''));
        $answer = trim(strip_tags((string) ($data['answer'] ?? ''), self::ANSWER_TAGS));
        if ($name === '' || self::text($answer) === '') {
            return null;
        }

        return [
            '@type' => 'Question',
            'name' => $name,
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
        ];
    }

    private static function text(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
