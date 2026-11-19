<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * The Product's `width`, `height`, `depth` and `weight` (QuantitativeValue) and its
 * `additionalProperty` list (PropertyValue), from the attributes mapped in the settings.
 *
 * A measure needs a number above zero: the leading number of the value, so `18`, `18,5` and an
 * option label like `122cm` all count, and `0` or an empty value prints nothing. The unit is always
 * the configured UN/CEFACT code, never read from the value. An additional property without a unit
 * prints its text as is.
 */
class ProductMeasures
{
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
        $node = [];
        foreach (Config::DIMENSIONS as $dimension) {
            $code = $this->config->getDimensionAttribute($dimension);
            $number = $code === null ? null : self::number($this->value($product, $code));
            if ($number !== null) {
                $node[$dimension] = [
                    '@type' => 'QuantitativeValue',
                    'value' => $number,
                    'unitCode' => $this->config->getDimensionUnit($dimension),
                ];
            }
        }

        $properties = [];
        foreach ($this->config->getAdditionalProperties() as $row) {
            $property = $this->property($product, $row['attribute'], $row['unit']);
            if ($property !== null) {
                $properties[] = $property;
            }
        }
        if ($properties !== []) {
            $node['additionalProperty'] = $properties;
        }

        return $node;
    }

    /**
     * The leading number of a value, above zero, as an int when it is whole.
     */
    public static function number(string $value): int|float|null
    {
        if (preg_match('/^(\d+(?:[.,]\d+)?)/', $value, $match) !== 1) {
            return null;
        }
        $number = (float) str_replace(',', '.', $match[1]);
        if ($number <= 0) {
            return null;
        }

        return floor($number) === $number ? (int) $number : $number;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function property(Product $product, string $code, string $unit): ?array
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute) {
            return null;
        }
        $value = $this->value($product, $code);
        if ($unit !== '') {
            $value = self::number($value);
        }
        if ($value === null || $value === '') {
            return null;
        }
        $name = trim((string) $attribute->getStoreLabel((int) $product->getStoreId()));
        $property = [
            '@type' => 'PropertyValue',
            'name' => $name === '' ? $code : $name,
            'value' => $value,
        ];
        if ($unit !== '') {
            $property['unitCode'] = $unit;
        }

        return $property;
    }

    /**
     * The attribute's store value as plain text: option labels for select attributes, tags stripped.
     */
    private function value(Product $product, string $code): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute) {
            return '';
        }

        $value = in_array($attribute->getFrontendInput(), ['select', 'multiselect', 'boolean'], true)
            ? $product->getAttributeText($code)
            : $product->getData($code);
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return '';
        }
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
