@extends('layouts.app')
@section('heading','Add products to track')
@section('content')
@if(! $connected)<div class="hint">WooCommerce is not connected yet. Open <a href="{{ route('settings') }}">Settings</a> first.</div>@endif
<div class="card"><p class="mute" style="margin-top:0">Search your store and pick only the products you want to watch. Nothing else is imported.</p>
<form method="get" class="row"><input name="q" value="{{ $term }}" placeholder="Search by product name or SKU" style="min-width:320px" autofocus><button class="btn primary">Search WooCommerce</button></form>
@if($error)<div class="flash error" style="margin-top:12px">{{ $error }}</div>@endif</div>
@if($term !== '' && ! $error)
<div class="card" style="padding:0"><table><tr><th>Product</th><th>SKU</th><th class="n">Price</th><th></th></tr>
@forelse($results as $w)
<tr><td>{{ $w['name'] }}<div class="small mute">{{ $w['type'] }}</div></td><td>{{ $w['sku'] ?: '-' }}</td><td class="n">{{ $w['type']==='variable' ? 'varies' : aed($w['sale'] ?: $w['regular']) }}</td>
<td class="n">@if($w['type']!=='variable')
 @if(in_array($w['id'].':',$tracked))<span class="pill ok">Tracking</span>@else<form method="post" action="{{ route('products.track') }}">@csrf<input type="hidden" name="woo_id" value="{{ $w['id'] }}"><button class="btn sm primary">Track</button></form>@endif
@endif</td></tr>
@foreach($w['variations'] as $v)<tr><td style="padding-left:30px" class="small">&rarr; {{ implode(', ', array_map(fn($a)=>trim(explode(':',$a,2)[1] ?? $a), $v['attributes'])) ?: 'Variation '.$v['id'] }}</td><td class="small">{{ $v['sku'] ?: '-' }}</td><td class="n small">{{ aed($v['sale'] ?: $v['regular']) }}</td>
<td class="n">@if(in_array($w['id'].':'.$v['id'],$tracked))<span class="pill ok">Tracking</span>@else<form method="post" action="{{ route('products.track') }}">@csrf<input type="hidden" name="woo_id" value="{{ $w['id'] }}"><input type="hidden" name="variation_id" value="{{ $v['id'] }}"><button class="btn sm primary">Track</button></form>@endif</td></tr>@endforeach
@empty<tr><td colspan="4" class="mute">No products found for "{{ $term }}".</td></tr>@endforelse
</table></div>@endif
<div class="card"><h3>Not in WooCommerce?</h3>
<form method="post" action="{{ route('products.manual') }}" class="form">@csrf
<div><label>Product name</label><input name="name" required></div><div><label>Category</label><input name="category"></div><div><label>Our price (AED)</label><input name="price" type="number" step="0.01"></div>
<div><button class="btn">Add manually</button></div></form></div>
@endsection
