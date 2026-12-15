<?php

namespace App\Services;

use App\Models\Competitor;
use App\Models\PriceHistory;
use App\Models\PriceSyncLog;
use App\Models\Product;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\RecommendationService;

/** Everything the product workspace needs, so the Desk and the product page show the same thing. */
class WorkspaceData
{
    public function __construct(private RecommendationService $recs)
    {
    }

    public function for(Product $product): array
    {
        $product->load(['links.competitor', 'costs' => fn ($q) => $q->orderByDesc('quoted_at')->orderByDesc('id'), 'currentCost']);
        $rec = $product->recommendation ?? $this->recs->recalculate($product);

        $history = PriceHistory::whereIn('competitor_link_id', $product->links->pluck('id'))
            ->where('is_suspect', false)->orderByDesc('checked_at')->limit(60)->get();

        return [
            'product' => $product,
            'rec' => $rec,
            'competitors' => Competitor::where('is_enabled', true)->orderBy('name')->get(),
            'history' => $history->take(40),
            'series' => $history->groupBy('competitor_link_id')->map(fn ($rows) => $rows->sortBy('checked_at')->pluck('effective_price')->map(fn ($v) => (float) $v)->values()->all()),
            'strategies' => PricingEngine::STRATEGIES,
            'logs' => PriceSyncLog::where('product_id', $product->id)->with('user')->latest('id')->limit(10)->get(),
        ];
    }
}
