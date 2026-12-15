<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use DOMDocument;

/**
 * Line diff of two layout XML documents, both reserialized with the same indentation so that only
 * content changes show up.
 */
class XmlDiff
{
    public const REMOVED = '-';
    public const ADDED = '+';
    public const SAME = ' ';

    /**
     * Diff lines in document order, each prefixed with REMOVED, ADDED or SAME.
     *
     * @param string $source
     * @param string $generated
     * @return list<string>
     */
    public function diff(string $source, string $generated): array
    {
        $a = self::lines($source);
        $b = self::lines($generated);
        $n = count($a);
        $m = count($b);

        // Longest common subsequence table, filled from the end so the walk below runs forwards.
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $result = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $result[] = self::SAME . $a[$i++];
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $result[] = self::REMOVED . $a[$i++];
            } else {
                $result[] = self::ADDED . $b[$j++];
            }
        }
        while ($i < $n) {
            $result[] = self::REMOVED . $a[$i++];
        }
        while ($j < $m) {
            $result[] = self::ADDED . $b[$j++];
        }

        return $result;
    }

    /**
     * Whether any line differs.
     *
     * @param list<string> $diff
     * @return bool
     */
    public static function hasChanges(array $diff): bool
    {
        foreach ($diff as $line) {
            if ($line[0] !== self::SAME) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pretty printed lines; XML that does not parse falls back to its raw lines.
     *
     * @param string $xml
     * @return list<string>
     */
    private static function lines(string $xml): array
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        $text = @$document->loadXML($xml) ? (string) $document->saveXML($document->documentElement) : $xml;

        return preg_split('/\R/', rtrim($text)) ?: [];
    }
}
