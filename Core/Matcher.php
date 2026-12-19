<?php

namespace Kanboard\Plugin\Veil\Core;

/**
 * Finds sensitive spans in text (spec R3). Pure.
 *
 * Terms are matched through a word trie rather than one large regex: the text is split into word tokens once,
 * and each token walks the trie as far as the following tokens allow, so the cost follows the text, not the dictionary, and no
 * term can break a pattern. Comparison is case-folded and NFC-normalised (when intl is loaded); a term matches only
 * whole tokens, with the same punctuation between them (any whitespace run counts as one space).
 *
 * Input must be valid UTF-8 (the scrubber guarantees it); invalid input yields no ranges.
 */
final class Matcher
{
    public const MIN_TERM_LENGTH = 3;

    private const WORD = '/[\p{L}\p{M}\p{N}_]+/u';

    private const EMAIL = '/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)*\.\p{L}{2,}/u';
    private const PHONE = '/(?<![\p{L}\p{N}_#.+\/\-])(?:\+\d{1,3}[ .\-]?)?(?:\(\d{1,4}\)[ .\-]?)?\d[\d .\-]{4,}\d(?![\p{L}\p{N}_])/u';
    private const MONEY = '/[$€£¥]\s?\d(?:[\d,.\s]*\d)?(?:\s?[KMBkmb](?![\p{L}\p{N}]))?|(?<![\p{L}\p{N}])\d(?:[\d,.\s]*\d)?\s?(?:USD|EUR|GBP|JPY|CAD|AUD|CHF)(?![\p{L}])/u';

    /**
     * Word trie: root[word] => node; node['n'][sep . "\0" . word] => node; node['e'] => list of [prefix, suffix]
     * for terms ending there.
     *
     * @var array<string, array>
     */
    private array $root = [];

    /** @param iterable<string> $terms */
    public function __construct(iterable $terms, private bool $contact = false, private bool $money = false)
    {
        foreach ($terms as $term) {
            $this->add((string) $term);
        }
    }

    public function isEmpty(): bool
    {
        return $this->root === [] && !$this->contact && !$this->money;
    }

    /** @return list<array{int, int}> merged byte ranges [start, end) */
    public function ranges(string $text): array
    {
        if ($text === '' || !mb_check_encoding($text, 'UTF-8')) {
            return [];
        }
        $ranges = $this->root === [] ? [] : $this->termRanges($text);
        if ($this->contact) {
            array_push($ranges, ...$this->patternRanges(self::EMAIL, $text));
            array_push($ranges, ...array_filter($this->patternRanges(self::PHONE, $text),
                fn (array $r) => self::isPhone(substr($text, $r[0], $r[1] - $r[0]))));
        }
        if ($this->money) {
            array_push($ranges, ...$this->patternRanges(self::MONEY, $text));
        }

        return self::merge($ranges);
    }

    private function add(string $term): void
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_TERM_LENGTH || !mb_check_encoding($term, 'UTF-8')) {
            return;
        }
        if (!preg_match_all(self::WORD, $term, $m, PREG_OFFSET_CAPTURE) || $m[0] === []) {
            return;
        }
        $words = [];
        $seps = [];
        $previousEnd = null;
        foreach ($m[0] as [$word, $offset]) {
            if ($previousEnd !== null) {
                $seps[] = self::sep(substr($term, $previousEnd, $offset - $previousEnd));
            }
            $words[] = self::fold($word);
            $previousEnd = $offset + strlen($word);
        }
        $node = &$this->root[$words[0]];
        $node ??= ['n' => [], 'e' => []];
        foreach ($seps as $k => $sep) {
            $node = &$node['n'][$sep . "\0" . $words[$k + 1]];
            $node ??= ['n' => [], 'e' => []];
        }
        $affix = [substr($term, 0, $m[0][0][1]), substr($term, $previousEnd)];
        if (!in_array($affix, $node['e'], true)) {
            $node['e'][] = $affix;
        }
        unset($node);
    }

    /** @return list<array{int, int}> */
    private function termRanges(string $text): array
    {
        if (!preg_match_all(self::WORD, $text, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $tokens = $m[0];
        $count = count($tokens);
        $folded = [];
        $fold = function (int $i) use (&$folded, $tokens): string {
            return $folded[$i] ??= self::fold($tokens[$i][0]);
        };
        $ranges = [];

        for ($i = 0; $i < $count; $i++) {
            $node = $this->root[$fold($i)] ?? null;
            $best = null;
            $k = $i;
            while ($node !== null) {
                $start = $tokens[$i][1];
                $end = $tokens[$k][1] + strlen($tokens[$k][0]);
                foreach ($node['e'] as [$prefix, $suffix]) {
                    $s = $start - strlen($prefix);
                    if ($prefix !== '' && ($s < 0 || substr($text, $s, strlen($prefix)) !== $prefix)) {
                        continue;
                    }
                    if ($suffix !== '' && substr($text, $end, strlen($suffix)) !== $suffix) {
                        continue;
                    }
                    $candidate = [$s, $end + strlen($suffix)];
                    if ($best === null || $candidate[1] - $candidate[0] > $best[1] - $best[0]) {
                        $best = $candidate;
                    }
                }
                if ($k + 1 >= $count || $node['n'] === []) {
                    break;
                }
                $sep = self::sep(substr($text, $end, $tokens[$k + 1][1] - $end));
                $node = $node['n'][$sep . "\0" . $fold($k + 1)] ?? null;
                $k++;
            }
            if ($best !== null) {
                $ranges[] = $best;
            }
        }

        return $ranges;
    }

    /** @return list<array{int, int}> */
    private function patternRanges(string $pattern, string $text): array
    {
        if (!preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        return array_map(static fn (array $hit) => [$hit[1], $hit[1] + strlen($hit[0])], $m[0]);
    }

    private static function isPhone(string $candidate): bool
    {
        $digits = strlen(preg_replace('/\D/', '', $candidate));
        if ($digits < 7 || $digits > 15) {
            return false;
        }

        return !preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate)
            && !preg_match('/^\d{1,3}(\.\d{1,3}){2,}$/', $candidate);
    }

    /** @param list<array{int, int}> $ranges */
    private static function merge(array $ranges): array
    {
        if ($ranges === []) {
            return [];
        }
        usort($ranges, static fn ($a, $b) => $a[0] <=> $b[0] ?: $b[1] <=> $a[1]);
        $merged = [array_shift($ranges)];
        foreach ($ranges as [$start, $end]) {
            $last = &$merged[count($merged) - 1];
            if ($start <= $last[1]) {
                $last[1] = max($last[1], $end);
            } else {
                $merged[] = [$start, $end];
            }
            unset($last);
        }

        return $merged;
    }

    private static function fold(string $word): string
    {
        if (preg_match('/[^\x00-\x7F]/', $word)) {
            if (class_exists(\Normalizer::class)) {
                $word = \Normalizer::normalize($word, \Normalizer::FORM_C) ?: $word;
            }

            return mb_strtolower($word, 'UTF-8');
        }

        return strtolower($word);
    }

    private static function sep(string $separator): string
    {
        return (string) preg_replace('/\s+/u', ' ', $separator);
    }
}
