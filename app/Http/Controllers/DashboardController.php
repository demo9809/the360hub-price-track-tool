<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Recommendation;

class DashboardController extends Controller
{
    public function index()
    {
        $recs = Recommendation::whereNull('superseded_at')->whereHas('product', fn ($q) => $q->where('is_tracked', true))->with('product')->get();
        $byStatus = $recs->groupBy('status')->map->count();
        $actionable = $recs->filter(fn ($r) => ! empty($r->inputs['actionable']))->sortBy(fn ($r) => $r->status === 'Profit at Risk' ? 0 : 1);

        return view('dashboard', [
            'tracked' => Product::where('is_tracked', true)->count(),
            'links' => CompetitorLink::where('is_enabled', true)->count(),
            'failing' => CompetitorLink::where('is_enabled', true)->where('consecutive_failures', '>', 0)->count(),
            'noLinks' => Product::where('is_tracked', true)->doesntHave('links')->count(),
            'byStatus' => $byStatus,
            'actionable' => $actionable->take(10),
            'review' => CompetitorLink::where('is_enabled', true)->where('match_status', 'needs_review')->count(),
            'staleCost' => $recs->where('status', 'Supplier Cost Outdated')->count(),
            'alerts' => Alert::whereNull('resolved_at')->whereNull('read_at')->orderByDesc('last_seen_at')->limit(8)->get(),
            'changes' => PriceHistory::with('link.product', 'link.competitor')->whereIn('change_type', ['increase', 'decrease', 'promo_started', 'unavailable'])->orderByDesc('checked_at')->limit(8)->get(),
            'competitors' => Competitor::withCount(['links' => fn ($q) => $q->where('is_enabled', true)])->orderBy('name')->get(),
            'recCount' => $recs->count(),
        ]);
    }
}
