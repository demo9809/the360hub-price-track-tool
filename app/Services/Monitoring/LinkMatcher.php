<?php

namespace App\Services\Monitoring;

/**
 * Decides whether a competitor page is the same product as ours.
 * It never guesses: a hard conflict means "mismatched", anything uncertain
 * means "needs review", and only a clean, well supported match is "high confidence".
 */
class LinkMatcher
{
    private const VARIANT_WORDS = ['plus', 'pro', 'max', 'ultra', 'mini', 'air', 'slim', 'digital', 'disc', 'lite', 'fe', 'fold', 'flip', 'se'];

    private const COLOURS = ['black', 'white', 'blue', 'red', 'green', 'silver', 'gray', 'grey', 'graphite', 'gold', 'pink', 'purple', 'orange', 'violet', 'titanium', 'midnight', 'starlight', 'burgundy', 'slate', 'lavender', 'teal', 'cream', 'beige', 'cobalt', 'yellow', 'bronze', 'natural', 'desert', 'ultramarine', 'cosmic', 'sage', 'mist'];

    private const VERSIONS = ['esim', 'international', 'uae', 'gcc', 'usa', 'preorder', 'middle'];

    private const STOP = ['the', 'and', 'with', 'for', 'new', 'smartphone', 'phone', 'mobile', 'edition', 'version', 'buy', 'in', 'uae', 'storage', 'model', 'of', 'a', 'an'];

    /** @return array{status:string,notes:string[],score:float} */
    public function assess(string $ourText, string $theirText): array
    {
        $a = $this->analyse($ourText);
        $b = $this->analyse($theirText);
        $hard = [];
        $soft = [];

        // Capacity (storage or memory). One side may omit the memory, but not contradict.
        if ($a['cap'] && $b['cap'] && ! $this->subset($a['cap'], $b['cap']) && ! $this->subset($b['cap'], $a['cap'])) {
            $hard[] = 'Storage or memory differs ('.$this->capText($a['cap']).' against '.$this->capText($b['cap']).').';
        }
        // Variant words such as plus, pro, max, slim, digital.
        $diff = array_diff(array_merge(array_diff($a['var'], $b['var']), array_diff($b['var'], $a['var'])), []);
        if ($diff) {
            $hard[] = 'Model variant differs: only one of the two mentions "'.implode('", "', array_values($diff)).'".';
        }
        // Model codes such as a56, s26, fa506ncg.
        foreach ([5, 6] as $mode) { // short codes (a56, s26) and long part numbers (fa506ncg) are compared separately
            $ca = array_values(array_filter($a['codes'], fn ($c) => $mode === 6 ? strlen($c) >= 6 : strlen($c) < 6));
            $cb = array_values(array_filter($b['codes'], fn ($c) => $mode === 6 ? strlen($c) >= 6 : strlen($c) < 6));
            if ($ca && $cb && ! $this->shares($ca, $cb)) {
                $hard[] = 'Model codes differ ('.implode(', ', array_slice($ca, 0, 3)).' against '.implode(', ', array_slice($cb, 0, 3)).').';
                break;
            }
        }
        // Generation numbers such as 17 and 17e.
        if ($a['gen'] && $b['gen'] && ! $this->subset($a['gen'], $b['gen']) && ! $this->subset($b['gen'], $a['gen'])) {
            $hard[] = 'Generation differs ('.implode(', ', $a['gen']).' against '.implode(', ', $b['gen']).').';
        }
        // Colour.
        $colourAgree = ! $a['col'] || ! $b['col'] || (bool) array_intersect($a['col'], $b['col']);
        if (! $colourAgree) {
            $soft[] = 'Colour differs ('.implode('/', $a['col']).' against '.implode('/', $b['col']).').';
        }
        // Region or SIM wording.
        if ($a['ver'] && $b['ver'] && ! array_intersect($a['ver'], $b['ver'])) {
            $soft[] = 'Version wording differs ('.implode('/', $a['ver']).' against '.implode('/', $b['ver']).'). Check they are the same product.';
        }

        $union = array_unique(array_merge($a['tokens'], $b['tokens']));
        $score = $union ? round(count(array_intersect($a['tokens'], $b['tokens'])) / count($union), 2) : 0.0;

        if ($hard) {
            return ['status' => 'mismatched', 'notes' => array_merge($hard, $soft), 'score' => $score];
        }
        if ($soft) {
            return ['status' => 'needs_review', 'notes' => $soft, 'score' => $score];
        }
        $capAgree = (! $a['cap'] && ! $b['cap']) || (bool) array_intersect($a['cap'], $b['cap']);
        $identity = $this->shares($a['codes'], $b['codes']) || array_intersect($a['gen'], $b['gen']);
        if ($capAgree && $colourAgree && $identity && $score >= 0.35) {
            return ['status' => 'high_confidence', 'notes' => ['Name, size, colour and model details agree.'], 'score' => $score];
        }

        return ['status' => 'needs_review', 'notes' => ['Not enough matching details to be sure. Please check the page.'], 'score' => $score];
    }

    private function analyse(string $text): array
    {
        $t = strtolower(html_entity_decode($text));
        $t = str_replace(['.html', '.htm'], ' ', $t);
        $t = str_replace('+', ' plus ', $t);
        $t = preg_replace('/\b(\d+(?:\.\d+)?)\s*-?\s*(gb|tb)\b/', ' $1$2 ', $t);
        $t = preg_replace('/[^a-z0-9.]+/', ' ', $t);
        $t = preg_replace('/\bdigi\b/', 'digital', $t);
        $t = preg_replace('/\bcd\b/', 'disc', $t);
        $t = preg_replace('/\bpre order\b/', 'preorder', $t);
        $tokens = array_values(array_filter(explode(' ', trim($t)), fn ($x) => $x !== ''));

        $cap = $codes = $gen = $col = $var = $ver = $sig = [];
        foreach ($tokens as $tok) {
            if (preg_match('/^(\d+(?:\.\d+)?)(gb|tb)$/', $tok, $m)) {
                $gb = $m[2] === 'tb' ? (float) $m[1] * 1024 : (float) $m[1];
                $cap[(string) $gb] = (string) $gb;

                continue;
            }
            if (in_array($tok, self::COLOURS, true)) {
                $col[$tok] = $tok;
            }
            if (in_array($tok, self::VARIANT_WORDS, true)) {
                $var[$tok] = $tok;
            }
            if (in_array($tok, self::VERSIONS, true)) {
                $ver[$tok] = $tok;
            }
            if (preg_match('/^\d{1,2}[a-z]?$/', $tok)) {
                $gen[$tok] = $tok;
            } elseif (preg_match('/^(?=.*[a-z])(?=.*\d)[a-z0-9]{2,}$/', $tok)
                && ! preg_match('/^\d+(hz|mm|mp|mah|inch|w|g|k|ghz|mhz|nits|fps|cm|v|in|nm|hr|h)$/', $tok)
                && ! preg_match('/^\d+x\d+$/', $tok)
                && ! in_array($tok, ['5g', '4g', '3g', '4k', '8k', '2k', 'wifi6', 'usbc'], true)) {
                $codes[$tok] = $tok;
            }
            $isStop = in_array($tok, self::STOP, true);
            if (! $isStop && strlen($tok) >= 2 && (! ctype_digit($tok) || strlen($tok) <= 2)) {
                $sig[$tok] = $tok;
            }
        }
        // a code like "x1504vap" should still match "x1504va": treat a code that starts with another as equal
        return [
            'cap' => array_values($cap), 'codes' => array_values($codes), 'gen' => array_values($gen),
            'col' => array_values($col), 'var' => array_values($var), 'ver' => array_values($ver), 'tokens' => array_values($sig),
        ];
    }

    /** Codes are shared when equal, or when one extends the other (x1504va and x1504vap). */
    private function shares(array $a, array $b): bool
    {
        foreach ($a as $x) {
            foreach ($b as $y) {
                if ($x === $y || (min(strlen($x), strlen($y)) >= 5 && (str_starts_with($x, $y) || str_starts_with($y, $x)))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The product name part of a link: the last meaningful URL segment, as words. */
    public static function urlText(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $segs = array_values(array_filter(explode('/', $path), fn ($s) => $s !== ''));
        while ($segs && (end($segs) === 'p' || ctype_digit((string) end($segs)))) {
            array_pop($segs);
        }
        $slug = $segs ? preg_replace('/\.html?$/', '', end($segs)) : '';

        return str_replace(['-', '_'], ' ', $slug);
    }

    private function subset(array $a, array $b): bool
    {
        return ! array_diff($a, $b);
    }

    private function capText(array $c): string
    {
        return implode('+', array_map(fn ($g) => ((float) $g >= 1024 ? ((float) $g / 1024).'TB' : ((float) $g).'GB'), $c));
    }
}
