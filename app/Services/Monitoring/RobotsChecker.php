<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Reads a site's robots.txt and tells whether our monitor may request a path. */
class RobotsChecker
{
    public function allowed(string $host, string $scheme, string $pathAndQuery): bool
    {
        $rules = Cache::remember('robots:'.$host, now()->addHours(24), fn () => $this->load($host, $scheme));

        return $this->evaluate($rules, $pathAndQuery);
    }

    private function load(string $host, string $scheme): array
    {
        try {
            $r = Http::withHeaders(['User-Agent' => config('priceintel.user_agent')])
                ->timeout(10)->withOptions(['allow_redirects' => false])->get("{$scheme}://{$host}/robots.txt");
        } catch (\Throwable) {
            return ['unavailable' => false, 'rules' => []]; // the real request will report the network problem
        }
        if ($r->serverError()) {
            return ['unavailable' => true, 'rules' => []]; // RFC 9309: treat as disallowed for now
        }
        if (! $r->successful()) {
            return ['unavailable' => false, 'rules' => []]; // no robots.txt means everything is allowed
        }

        return ['unavailable' => false, 'rules' => $this->parse($r->body())];
    }

    /** @return array<int,array{0:string,1:string}> rules that apply to us: [allow|disallow, pattern] */
    public function parse(string $body): array
    {
        $ua = strtolower(explode('/', (string) config('priceintel.user_agent'))[0]);
        $groups = [];
        $current = null;
        $lastWasAgent = false;
        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if (! $lastWasAgent) {
                    $current = count($groups);
                    $groups[$current] = ['agents' => [], 'rules' => []];
                }
                $groups[$current]['agents'][] = strtolower($v);
                $lastWasAgent = true;
            } elseif (in_array($k, ['allow', 'disallow'], true) && $current !== null) {
                $groups[$current]['rules'][] = [$k, $v];
                $lastWasAgent = false;
            } else {
                $lastWasAgent = false;
            }
        }
        $specific = $star = null;
        foreach ($groups as $g) {
            foreach ($g['agents'] as $a) {
                if ($a !== '*' && $a !== '' && str_contains($ua, $a)) {
                    $specific = array_merge($specific ?? [], $g['rules']);
                }
                if ($a === '*') {
                    $star = array_merge($star ?? [], $g['rules']);
                }
            }
        }

        return $specific ?? $star ?? [];
    }

    public function evaluate(array $loaded, string $path): bool
    {
        if (! empty($loaded['unavailable'])) {
            return false;
        }
        $rules = $loaded['rules'] ?? $loaded;
        $best = null;
        $bestLen = -1;
        foreach ($rules as [$type, $pattern]) {
            if ($pattern === '') {
                continue; // an empty Disallow allows everything
            }
            if ($this->matches($pattern, $path)) {
                $len = strlen($pattern);
                if ($len > $bestLen || ($len === $bestLen && $type === 'allow')) {
                    $best = $type;
                    $bestLen = $len;
                }
            }
        }

        return $best !== 'disallow';
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $regex = preg_quote(rtrim($pattern, '$'), '#');
        $regex = str_replace('\*', '.*', $regex);

        return (bool) preg_match('#^'.$regex.($anchored ? '$' : '').'#i', $path);
    }
}
