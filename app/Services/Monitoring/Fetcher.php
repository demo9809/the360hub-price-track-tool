<?php

namespace App\Services\Monitoring;

use App\Models\Competitor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The only place that talks to competitor websites.
 * Honest user agent, robots.txt respected, only the competitor's own host,
 * and a block is reported, never worked around.
 */
class Fetcher
{
    private const BLOCK_MARKERS = ['just a moment', 'cf-challenge', 'cf_chl_', 'captcha', 'attention required', 'access denied', 'verify you are human', 'are you a robot'];

    public function __construct(private RobotsChecker $robots) {}

    public function get(Competitor $competitor, string $url, bool $json = false, ?int $timeout = null): FetchResponse
    {
        $start = microtime(true);
        $ms = fn () => (int) ((microtime(true) - $start) * 1000);
        $timeout ??= (int) app(\App\Services\Settings::class)->get('monitoring.request_timeout', 20);

        for ($hop = 0; $hop <= 3; $hop++) {
            $p = parse_url($url);
            $scheme = strtolower($p['scheme'] ?? '');
            $host = strtolower($p['host'] ?? '');
            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                return new FetchResponse('http_error', message: 'The link is not a valid web address.', durationMs: $ms());
            }
            if (! $this->sameSite($host, $competitor->host())) {
                return new FetchResponse('http_error', message: "The link does not belong to {$competitor->name} ({$competitor->host()}).", durationMs: $ms());
            }
            $path = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
            if (! $this->robots->allowed($host, $scheme, $path)) {
                return new FetchResponse('blocked_by_robots', message: 'The site\'s robots.txt does not allow automated access to this page.', durationMs: $ms());
            }
            try {
                $r = Http::withHeaders([
                    'User-Agent' => config('priceintel.user_agent'),
                    'Accept' => $json ? 'application/json' : 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'en',
                ])->timeout($timeout)->connectTimeout(10)->withOptions(['allow_redirects' => false])->get($url);
            } catch (ConnectionException $e) {
                return new FetchResponse('timeout', message: 'The site did not respond in time or could not be reached.', durationMs: $ms());
            }
            if (in_array($r->status(), [301, 302, 303, 307, 308], true) && $r->header('Location')) {
                $url = $this->absolute($r->header('Location'), $scheme, $host);

                continue;
            }
            $body = $r->body();
            if ($this->looksBlocked($r->status(), $body, $json)) {
                return new FetchResponse('blocked', null, $r->status(), 'The site is asking for a bot check or refusing automated access. It was not bypassed.', $ms());
            }
            if (in_array($r->status(), [404, 410], true)) {
                return new FetchResponse('not_found', null, $r->status(), 'The page was not found (it may have been removed).', $ms());
            }
            if (! $r->successful()) {
                return new FetchResponse('http_error', null, $r->status(), 'The site answered with HTTP '.$r->status().'.', $ms());
            }

            return new FetchResponse('ok', $body, $r->status(), null, $ms());
        }

        return new FetchResponse('http_error', message: 'Too many redirects.', durationMs: $ms());
    }

    private function sameSite(string $host, string $competitorHost): bool
    {
        $strip = fn (string $h) => preg_replace('/^www\./', '', $h);

        return $strip($host) === $strip($competitorHost);
    }

    private function absolute(string $loc, string $scheme, string $host): string
    {
        if (preg_match('#^https?://#i', $loc)) {
            return $loc;
        }

        return $scheme.'://'.$host.'/'.ltrim($loc, '/');
    }

    private function looksBlocked(int $status, string $body, bool $json): bool
    {
        if (in_array($status, [401, 403, 429], true)) {
            return true;
        }
        if ($json && $status === 200) {
            return false;
        }
        $head = strtolower(substr($body, 0, 6000));
        if ($status === 503) {
            return true;
        }
        if ($status >= 400) {
            return false;
        }
        // A real product page is large. A short page with a challenge phrase is a bot check.
        if (strlen($body) < 20000) {
            foreach (self::BLOCK_MARKERS as $m) {
                if (str_contains($head, $m)) {
                    return true;
                }
            }
        }

        return false;
    }
}
