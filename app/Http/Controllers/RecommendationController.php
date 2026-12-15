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
    /** The old table lives on the Desk now; keep old bookmarks working. */
    public function index(Request $r)
    {
        return redirect()->route('dashboard', array_filter(['show' => $r->query('show')]));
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
