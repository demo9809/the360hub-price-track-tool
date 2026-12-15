<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\Product;
use App\Services\Monitoring\PriceChecker;
use App\Services\Pricing\RecommendationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LinkController extends Controller
{
    public function store(Request $r, Product $product)
    {
        $d = $r->validate(['competitor_id' => 'required|exists:competitors,id', 'url' => 'required|url|max:1000']);
        $c = Competitor::findOrFail($d['competitor_id']);
        $host = fn ($u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        if ($host($d['url']) !== preg_replace('/^www\./', '', $c->host())) {
            throw ValidationException::withMessages(['url' => "That link is not on {$c->host()}. Paste the product page address from {$c->name}."]);
        }
        $canon = CompetitorLink::canonicalize($d['url']);
        if ($dup = CompetitorLink::where('competitor_id', $c->id)->where('canonical_url', $canon)->first()) {
            throw ValidationException::withMessages(['url' => 'That page is already linked'.($dup->product_id === $product->id ? ' on this product.' : ' to another product: '.$dup->product->name.'.')]);
        }
        $link = CompetitorLink::create([
            'product_id' => $product->id, 'competitor_id' => $c->id, 'url' => trim($d['url']), 'canonical_url' => $canon,
            'match_status' => 'needs_review', 'match_notes' => 'New link. Checking now.', 'next_check_at' => now(),
        ]);
        ActivityLog::record('link_added', $link, ['url' => $d['url']]);

        return $this->runCheck($link, 'Link added.');
    }

    public function update(Request $r, CompetitorLink $link, RecommendationService $recs)
    {
        $d = $r->validate([
            'is_enabled' => 'nullable|boolean', 'match_status' => 'nullable|in:verified,needs_review,mismatched',
            'check_interval_minutes' => 'nullable|integer|min:15|max:10080', 'confirm_suspect' => 'nullable|boolean',
        ]);
        $upd = [];
        if ($r->has('is_enabled')) {
            $upd['is_enabled'] = $r->boolean('is_enabled');
        }
        if (! empty($d['match_status'])) {
            $upd += ['match_status' => $d['match_status'], 'matched_by' => $r->user()->id, 'match_notes' => 'Set by '.$r->user()->name.' on '.dt(now())];
        }
        if ($r->exists('check_interval_minutes')) {
            $upd['check_interval_minutes'] = $d['check_interval_minutes'] ?? null;
        }
        if ($r->boolean('confirm_suspect') && $link->last_is_suspect) {
            $h = $link->history()->where('is_suspect', true)->first();
            if ($h) {
                // history is never edited: record the confirmation as a new, normal reading
                \App\Models\PriceHistory::create([
                    'competitor_link_id' => $link->id, 'checked_at' => now(), 'source' => 'manual', 'entered_by' => $r->user()->id,
                    'title' => $h->title, 'regular_price' => $h->regular_price, 'sale_price' => $h->sale_price, 'effective_price' => $h->effective_price,
                    'currency' => $h->currency, 'availability' => $h->availability, 'change_type' => 'confirmed',
                    'previous_effective_price' => $link->last_effective_price, 'is_suspect' => false,
                ]);
                $upd += ['last_regular_price' => $h->regular_price, 'last_sale_price' => $h->sale_price, 'last_effective_price' => $h->effective_price,
                    'last_availability' => $h->availability, 'last_success_at' => now(), 'last_is_suspect' => false, 'last_status' => 'ok', 'last_error' => null];
            }
        }
        $link->update($upd);
        ActivityLog::record('link_updated', $link, $upd);
        $recs->recalculate($link->product);

        return back()->with('ok', 'Link updated.');
    }

    public function check(CompetitorLink $link)
    {
        return $this->runCheck($link, null);
    }

    public function manual(Request $r, CompetitorLink $link, PriceChecker $checker)
    {
        $d = $r->validate(['regular' => 'required|numeric|gt:0', 'sale' => 'nullable|numeric|gt:0', 'availability' => 'required|in:in_stock,out_of_stock,unknown']);
        $checker->recordManual($link, (string) $d['regular'], isset($d['sale']) ? (string) $d['sale'] : null, $d['availability'], $r->user());
        ActivityLog::record('manual_price', $link, ['price' => $d['regular']]);

        return back()->with('ok', 'Price saved. It is marked as entered by hand.');
    }

    public function remove(CompetitorLink $link)
    {
        $product = $link->product;
        if ($link->history()->exists()) {
            $link->update(['is_enabled' => false]);
            $msg = 'The link has price history, so it was switched off instead of deleted.';
        } else {
            \App\Models\MonitoringLog::where('competitor_link_id', $link->id)->delete();
            $link->delete();
            $msg = 'Link removed.';
        }
        ActivityLog::record('link_removed', $product);
        app(RecommendationService::class)->recalculate($product);

        return back()->with('ok', $msg);
    }

    private function runCheck(CompetitorLink $link, ?string $prefix)
    {
        $o = app(PriceChecker::class)->check($link->fresh());
        $msg = match ($o) {
            'ok' => 'Price read successfully.',
            'skipped', 'paused' => 'This competitor is switched off or paused, so no check was made.',
            default => 'The check did not work: '.($link->fresh()->last_error ?: $o),
        };

        return back()->with($o === 'ok' ? 'ok' : 'error', trim(($prefix ? $prefix.' ' : '').$msg));
    }
}
