<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * The Product's `hasCertification` list (Certification), from the attribute mapped in the settings.
 *
 * Every value of that attribute (one for a text or select, each option for a multiselect) is one
 * Certification named after the value's store label. `issuedBy` is the first configured issuer
 * whose name occurs as a whole word in that label, so `FSC Mix 70%` is issued by FSC; a label that
 * names no configured issuer prints a Certification without `issuedBy`.
 */
class ProductCertifications
{
    /** More values than this are cut: a product carries a few certifications, not dozens. */
    public const MAX_CERTIFICATIONS = 10;

    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * The properties to merge into the Product node; empty when nothing is mapped or has a value.
     *
     * @return array<string, mixed>
     */
    public function build(Product $product): array
    {
        $code = $this->config->getCertificationAttribute();
        if ($code === null) {
            return [];
        }

        $issuers = $this->config->getCertificationIssuers();
        $certifications = [];
        foreach (array_slice($this->labels($product, $code), 0, self::MAX_CERTIFICATIONS) as $label) {
            $certification = ['@type' => 'Certification', 'name' => $label];
            $issuer = self::issuer($label, $issuers);
            if ($issuer !== null) {
                $certification['issuedBy'] = ['@type' => 'Organization', 'name' => $issuer];
            }
            $certifications[] = $certification;
        }

        return $certifications === [] ? [] : ['hasCertification' => $certifications];
    }

    /**
     * The first issuer that occurs in the label as a whole word, ignoring case.
     *
     * @param list<string> $issuers
     */
    public static function issuer(string $label, array $issuers): ?string
    {
        foreach ($issuers as $issuer) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($issuer, '/') . '(?![\p{L}\p{N}])/iu';
            if (preg_match($pattern, $label) === 1) {
                return $issuer;
            }
        }

        return null;
    }

    /**
     * The attribute's store values as plain text, one per option, without empty or repeated ones.
     *
     * @return list<string>
     */
    private function labels(Product $product, string $code): array
    {
        $attribute = $product->getResource()->getAttribute($code);
        // A Yes/No attribute names no certification; its "No" would print as one.
        if (!$attribute || $attribute->getFrontendInput() === 'boolean') {
            return [];
        }

        $value = in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true)
            ? $product->getAttributeText($code)
            : $product->getData($code);
        $values = is_array($value) ? $value : [$value];
        $labels = [];
        foreach ($values as $item) {
            if (!is_scalar($item) && !$item instanceof \Stringable) {
                continue;
            }
            $text = html_entity_decode(strip_tags((string) $item), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));
            if ($text !== '' && !in_array($text, $labels, true)) {
                $labels[] = $text;
            }
        }

        return $labels;
    }
}
