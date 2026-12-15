<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competitor;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Services\Monitoring\PriceChecker;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\RecommendationService;
use App\Services\Woo\ProductTracker;
use App\Services\Woo\WooClient;
use App\Services\Woo\WooException;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $r)
    {
        $q = Product::query()->where('is_tracked', true)->with(['links.competitor', 'currentCost', 'recommendation']);
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%"));
        }
        if ($c = $r->query('category')) {
            $q->where('category', $c);
        }
        $products = $q->orderBy('name')->get();
        if ($st = $r->query('status')) {
            $products = $products->filter(fn ($p) => ($p->recommendation->status ?? 'Not calculated') === $st)->values();
        }
        if ($r->query('filter') === 'no_links') {
            $products = $products->filter(fn ($p) => $p->links->isEmpty())->values();
        }

        return view('products.index', [
            'products' => $products, 'competitors' => Competitor::orderBy('name')->get(),
            'categories' => Product::where('is_tracked', true)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'statuses' => ['Price Competitive', 'Price Too High', 'Price Too Low', 'Profit at Risk', 'Insufficient Market Data', 'Supplier Cost Outdated', 'Product Match Requires Review', 'Market Below Minimum', 'Settings Need Attention'],
        ]);
    }

    public function show(Product $product, RecommendationService $recs)
    {
        $product->load(['links.competitor', 'costs' => fn ($q) => $q->orderByDesc('quoted_at')->orderByDesc('id'), 'currentCost']);
        $rec = $product->recommendation ?? $recs->recalculate($product);

        return view('products.show', [
            'product' => $product, 'rec' => $rec, 'competitors' => Competitor::where('is_enabled', true)->orderBy('name')->get(),
            'history' => PriceHistory::whereIn('competitor_link_id', $product->links->pluck('id'))->where('is_suspect', false)->orderByDesc('checked_at')->limit(40)->get(),
            'strategies' => PricingEngine::STRATEGIES,
            'logs' => \App\Models\PriceSyncLog::where('product_id', $product->id)->with('user')->latest('id')->limit(10)->get(),
        ]);
    }

    public function add(Request $r, WooClient $woo)
    {
        $results = [];
        $error = null;
        $term = trim((string) $r->query('q'));
        if ($term !== '') {
            try {
                $results = $woo->search($term, max(1, (int) $r->query('page', 1)));
                foreach ($results as &$w) {
                    $w['variations'] = [];
                    if ($w['type'] === 'variable') {
                        $w['variations'] = $woo->variations($w['id']);
                    }
                }
            } catch (WooException $e) {
                $error = $e->getMessage();
            }
        }
        $tracked = Product::where('source', 'woo')->get()->map(fn ($p) => $p->woo_product_id.':'.$p->woo_variation_id)->all();

        return view('products.add', ['results' => $results, 'error' => $error, 'term' => $term, 'connected' => $woo->configured(), 'tracked' => $tracked]);
    }

    public function track(Request $r, WooClient $woo, ProductTracker $tracker)
    {
        $d = $r->validate(['woo_id' => 'required|integer', 'variation_id' => 'nullable|integer']);
        try {
            $parent = $woo->product((int) $d['woo_id']);
            abort_unless($parent, 404);
            if (! empty($d['variation_id'])) {
                $v = $woo->variation((int) $d['woo_id'], (int) $d['variation_id']);
                abort_unless($v, 404);
                $p = $tracker->track($v, $parent);
            } else {
                $p = $tracker->track($parent);
            }
        } catch (WooException $e) {
            return back()->with('error', $e->getMessage());
        }
        ActivityLog::record('product_tracked', $p);

        return redirect()->route('products.show', $p)->with('ok', 'Now tracking this product. Add competitor links and a supplier cost to get recommendations.');
    }

    public function manual(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'category' => 'nullable|string|max:255', 'price' => 'nullable|numeric|min:0']);
        $p = Product::create(['source' => 'manual', 'name' => $d['name'], 'original_name' => $d['name'], 'category' => $d['category'] ?? null, 'woo_regular_price' => $d['price'] ?? null, 'is_tracked' => true]);
        ActivityLog::record('product_created', $p);

        return redirect()->route('products.show', $p);
    }

    public function sync(WooClient $woo, ProductTracker $tracker)
    {
        if (! $woo->configured()) {
            return back()->with('error', 'WooCommerce is not connected yet.');
        }
        [$u, $f, $m] = $tracker->syncTracked();

        return back()->with($f ? 'error' : 'ok', "Refreshed {$u} tracked products from WooCommerce".($f ? ", {$f} failed. ".($m[0] ?? '') : '.'));
    }

    public function untrack(Product $product)
    {
        $product->update(['is_tracked' => false]);
        ActivityLog::record('product_untracked', $product);

        return redirect()->route('products.index')->with('ok', 'Stopped tracking "'.$product->name.'". Its history is kept.');
    }

    public function strategy(Request $r, Product $product, RecommendationService $recs)
    {
        $d = $r->validate(['strategy' => 'nullable|in:'.implode(',', array_keys(PricingEngine::STRATEGIES)), 'manual_price' => 'nullable|numeric|min:0']);
        $product->update(['strategy' => $d['strategy'] ?: null, 'manual_price' => $d['manual_price'] ?? null]);
        ActivityLog::record('strategy_changed', $product, ['strategy' => $d['strategy'] ?? null]);
        $recs->recalculate($product);

        return back()->with('ok', 'Pricing strategy saved.');
    }

    public function checkAll(Product $product, PriceChecker $checker)
    {
        $n = 0;
        $bad = 0;
        foreach ($product->links()->where('is_enabled', true)->with('competitor')->get() as $l) {
            $o = $checker->check($l);
            $o === 'ok' ? $n++ : ($o === 'skipped' ? null : $bad++);
        }

        return back()->with($bad ? 'error' : 'ok', "Checked links: {$n} succeeded".($bad ? ", {$bad} could not be read. See the status column." : '.'));
    }
}
