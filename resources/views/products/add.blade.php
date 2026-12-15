@extends('layouts.app')
@section('heading','Add products to track')
@section('sub','Search your store and pick only the products you want to watch. Nothing else is imported.')
@section('content')
@if(! $connected)<p class="mb-4 border-l-2 border-warn bg-warn-bg px-3 py-2 text-sm">WooCommerce is not connected yet. Open <a href="{{ route('settings') }}#woo">Settings</a> first.</p>@endif
<form method="get" class="mb-4 flex max-w-xl gap-2"><input name="q" value="{{ $term }}" placeholder="Product name or SKU" class="inp" autofocus aria-label="Search WooCommerce"><button class="btn btn-solid shrink-0">Search store</button></form>
@if($error)<p class="mb-4 border-l-2 border-bad bg-bad-bg px-3 py-2 text-sm">{{ $error }}</p>@endif
@if($term !== '' && ! $error)
<div class="panel mb-6 overflow-x-auto"><table class="table-x"><thead><tr><th>Product</th><th>SKU</th><th class="r">Price</th><th></th></tr></thead><tbody>
@forelse($results as $w)
<tr><td>{{ $w['name'] }}<div class="text-xs text-muted">{{ $w['type'] }}</div></td><td class="num text-xs">{{ $w['sku'] ?: '-' }}</td><td class="r num">{{ $w['type']==='variable' ? 'varies' : aed($w['sale'] ?: $w['regular']) }}</td>
<td class="r">@if($w['type']!=='variable')
 @if(in_array($w['id'].':',$tracked))<span class="chip chip-ok">Tracking</span>@else<form method="post" action="{{ route('products.track') }}">@csrf<input type="hidden" name="woo_id" value="{{ $w['id'] }}"><button class="btn btn-sm btn-solid">Track</button></form>@endif
@endif</td></tr>
@foreach($w['variations'] as $v)<tr class="bg-wash"><td class="pl-8 text-xs">{{ implode(', ', array_map(fn($a)=>trim(explode(':',$a,2)[1] ?? $a), $v['attributes'])) ?: 'Variation '.$v['id'] }}</td><td class="num text-xs">{{ $v['sku'] ?: '-' }}</td><td class="r num text-xs">{{ aed($v['sale'] ?: $v['regular']) }}</td>
<td class="r">@if(in_array($w['id'].':'.$v['id'],$tracked))<span class="chip chip-ok">Tracking</span>@else<form method="post" action="{{ route('products.track') }}">@csrf<input type="hidden" name="woo_id" value="{{ $w['id'] }}"><input type="hidden" name="variation_id" value="{{ $v['id'] }}"><button class="btn btn-sm btn-solid">Track</button></form>@endif</td></tr>@endforeach
@empty<tr><td colspan="4" class="py-8 text-center text-muted">No products found for "{{ $term }}".</td></tr>@endforelse
</tbody></table></div>@endif
<details class="panel max-w-3xl"><summary class="px-4 py-3 text-sm font-medium">Not in WooCommerce? Add a product by hand</summary>
<form method="post" action="{{ route('products.manual') }}" class="grid gap-3 border-t border-line px-4 py-4 sm:grid-cols-3">@csrf
<div><label class="lbl" for="m-n">Product name</label><input id="m-n" name="name" required class="inp"></div>
<div><label class="lbl" for="m-c">Category</label><input id="m-c" name="category" class="inp"></div>
<div><label class="lbl" for="m-p">Our price (AED)</label><input id="m-p" name="price" type="number" step="0.01" class="inp num"></div>
<div class="sm:col-span-3"><button class="btn">Add manually</button></div></form></details>
@endsection
