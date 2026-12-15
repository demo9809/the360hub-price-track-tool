<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\SupplierCost;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Services\Settings;
use App\Services\Woo\WooClient;
use App\Services\WorkspaceData;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const ATTENTION = ['Supplier Cost Outdated', 'Insufficient Market Data', 'Product Match Requires Review', 'Settings Need Attention', 'Profit at Risk'];

    public function index(Request $r, WorkspaceData $workspace, Settings $settings, WooClient $woo)
    {
        $products = Product::where('is_tracked', true)->with('recommendation')->orderBy('name')->get();
        $isActionable = fn ($p) => ! empty($p->recommendation?->inputs['actionable']);
        $isAttention = fn ($p) => in_array($p->recommendation?->status, self::ATTENTION, true);

        $counts = [
            'actionable' => $products->filter($isActionable)->count(),
            'attention' => $products->filter($isAttention)->count(),
            'all' => $products->count(),
        ];
        $show = $r->query('show');
        if (! isset($counts[$show])) {
            $show = $counts['actionable'] > 0 ? 'actionable' : 'all';
        }
        $queue = match ($show) {
            'actionable' => $products->filter($isActionable),
            'attention' => $products->filter($isAttention),
            default => $products,
        };
        $queue = $queue->sortBy(fn ($p) => [$p->recommendation?->status === 'Profit at Risk' ? 0 : 1, $p->name])->values();

        $explicit = $r->filled('p');
        $selected = $explicit ? $products->firstWhere('id', (int) $r->query('p')) : $queue->first();
        if ($explicit && ! $selected) {
            return redirect()->route('dashboard');
        }

        return view('dashboard', [
            'queue' => $queue, 'show' => $show, 'counts' => $counts,
            'selected' => $selected, 'explicit' => $explicit,
            'work' => $selected ? $workspace->for($selected) : null,
            'stats' => [
                'tracked' => $products->count(),
                'risk' => $products->where('recommendation.status', 'Profit at Risk')->count(),
                'failing' => CompetitorLink::where('is_enabled', true)->where('consecutive_failures', '>', 0)->count(),
                'noLinks' => Product::where('is_tracked', true)->doesntHave('links')->count(),
                'review' => CompetitorLink::where('is_enabled', true)->where('match_status', 'needs_review')->count(),
                'links' => CompetitorLink::where('is_enabled', true)->count(),
            ],
            'setup' => [
                'woo' => $woo->configured(),
                'products' => $products->isNotEmpty(),
                'links' => CompetitorLink::exists(),
                'costs' => SupplierCost::exists(),
            ],
            'stop' => $settings->bool('publish.emergency_stop'),
            'changes' => PriceHistory::with('link.product', 'link.competitor')->whereIn('change_type', ['increase', 'decrease', 'promo_started', 'unavailable'])->orderByDesc('checked_at')->limit(6)->get(),
            'competitors' => Competitor::withCount(['links' => fn ($q) => $q->where('is_enabled', true)])->orderBy('name')->get(),
            'alertCount' => Alert::whereNull('resolved_at')->whereNull('read_at')->count(),
        ]);
    }
}
