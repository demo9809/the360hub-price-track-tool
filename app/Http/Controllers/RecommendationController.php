<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\PriceSyncLog;
use App\Models\Product;
use App\Models\Recommendation;
use App\Services\Pricing\RecommendationService;
use App\Services\Publishing\Publisher;
use Illuminate\Http\Request;

class RecommendationController extends Controller
{
    public function index(Request $r)
    {
        $recs = Recommendation::whereNull('superseded_at')->whereHas('product', fn ($q) => $q->where('is_tracked', true))->with('product.currentCost')->get();
        $filter = $r->query('show', 'actionable');
        if ($filter === 'actionable') {
            $recs = $recs->filter(fn ($x) => ! empty($x->inputs['actionable']));
        } elseif ($filter === 'attention') {
            $recs = $recs->filter(fn ($x) => in_array($x->status, ['Supplier Cost Outdated', 'Insufficient Market Data', 'Product Match Requires Review', 'Settings Need Attention', 'Profit at Risk']));
        }

        return view('recommendations', ['recs' => $recs->sortBy(fn ($x) => [$x->status === 'Profit at Risk' ? 0 : 1, $x->product->name])->values(), 'show' => $filter]);
    }

    public function recalculate(Product $product, RecommendationService $recs)
    {
        $recs->recalculate($product);

        return back()->with('ok', 'Recommendation recalculated.');
    }

    public function publish(Request $r, Product $product, Publisher $publisher)
    {
        $d = $r->validate([
            'price' => 'required|numeric|gt:0', 'recommendation_id' => 'nullable|integer', 'override' => 'nullable|boolean',
            'reason' => 'nullable|string|max:500', 'note' => 'nullable|string|max:500',
        ]);
        $basis = ! empty($d['recommendation_id']) ? Recommendation::where('product_id', $product->id)->find($d['recommendation_id']) : null;
        $log = $publisher->publish($product, (string) $d['price'], $r->user(), $basis, $r->boolean('override'), $d['reason'] ?? null, $d['note'] ?? null);
        \App\Models\ActivityLog::record('price_publish_'.$log->status, $product, ['price' => $d['price']]);

        if ($log->status === 'success') {
            return back()->with('ok', 'Price updated in WooCommerce: '.aed($log->new_price).'.');
        }
        $failed = collect($log->safety_checks)->where('passed', false)->map(fn ($c) => $c['message'])->implode(' ');

        return back()->with('error', ($log->status === 'blocked' ? 'Not published. ' : 'WooCommerce did not accept the change. ').($failed ?: $log->response_body))
            ->with('blocked_checks', $log->status === 'blocked' ? $log->safety_checks : null)->withInput();
    }

    public function dismiss(Request $r, Product $product)
    {
        Approval::create([
            'recommendation_id' => $product->recommendation->id ?? null, 'product_id' => $product->id, 'status' => 'rejected',
            'note' => $r->input('note'), 'decided_by' => $r->user()->id, 'decided_at' => now(),
        ]);

        return back()->with('ok', 'Recommendation rejected and recorded.');
    }

    public function log()
    {
        return view('price-updates', ['logs' => PriceSyncLog::with('product', 'user')->latest('id')->paginate(40)]);
    }
}
