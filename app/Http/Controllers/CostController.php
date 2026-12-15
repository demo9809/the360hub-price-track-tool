<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\SupplierCost;
use App\Services\Pricing\RecommendationService;
use Illuminate\Http\Request;

class CostController extends Controller
{
    public function store(Request $r, Product $product, RecommendationService $recs)
    {
        $d = $r->validate([
            'supplier_name' => 'required|string|max:120', 'purchase_price' => 'required|numeric|gt:0',
            'shipping_cost' => 'nullable|numeric|min:0', 'other_cost' => 'nullable|numeric|min:0',
            'quoted_at' => 'nullable|date|before_or_equal:today', 'valid_until' => 'nullable|date', 'notes' => 'nullable|string|max:500',
        ]);
        $product->costs()->where('is_current', true)->update(['is_current' => false]);
        $c = $product->costs()->create([
            'supplier_name' => $d['supplier_name'], 'purchase_price' => $d['purchase_price'],
            'shipping_cost' => $d['shipping_cost'] ?? 0, 'other_cost' => $d['other_cost'] ?? 0,
            'quoted_at' => $d['quoted_at'] ?? now()->toDateString(), 'valid_until' => $d['valid_until'] ?? null,
            'notes' => $d['notes'] ?? null, 'is_current' => true, 'entered_by' => $r->user()->id,
        ]);
        ActivityLog::record('cost_added', $c, ['product' => $product->name]);
        $recs->recalculate($product);

        return back()->with('ok', 'Supplier cost saved and the recommendation was updated.');
    }
}
