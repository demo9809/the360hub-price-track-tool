<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

/** Feeds the Ctrl K search box. Only tracked products are listed. */
class SearchController extends Controller
{
    public function __invoke(Request $r)
    {
        $term = trim((string) $r->query('q'));
        if ($term === '') {
            return response()->json(['products' => []]);
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $products = Product::where('is_tracked', true)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('category', 'like', $like))
            ->orderBy('name')->limit(8)->get(['id', 'name', 'sku', 'category']);

        return response()->json(['products' => $products->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category, 'url' => route('products.show', $p),
        ])->values()]);
    }
}
