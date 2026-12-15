@extends('layouts.app')
@section('heading','Products')
@section('content')
<div class="card"><form method="get" class="row">
  <input name="q" value="{{ request('q') }}" placeholder="Search name or SKU">
  <select name="category"><option value="">All categories</option>@foreach($categories as $c)<option @selected(request('category')===$c)>{{ $c }}</option>@endforeach</select>
  <select name="status"><option value="">All statuses</option>@foreach($statuses as $s)<option @selected(request('status')===$s)>{{ $s }}</option>@endforeach</select>
  <select name="filter"><option value="">Everything</option><option value="no_links" @selected(request('filter')==='no_links')>No competitor links</option></select>
  <button class="btn">Filter</button>
  @if(auth()->user()->canManage())
  <span class="right row"><a class="btn primary" href="{{ route('products.add') }}">Add products</a>
  <form method="post" action="{{ route('products.sync') }}">@csrf<button class="btn">Refresh our prices</button></form></span>
  @endif
</form></div>
<div class="card flush"><table class="stack">
<tr><th>Product</th><th class="n">Our price</th>@foreach($competitors as $c)<th class="n">{{ $c->name }}</th>@endforeach<th class="n">Suggested</th><th>Status</th></tr>
@forelse($products as $p)
<tr><td class="first"><a href="{{ route('products.show',$p) }}">{{ $p->name }}</a><div class="small mute">{{ $p->category }}{{ $p->sku ? ' / '.$p->sku : '' }}</div></td>
<td class="n" data-label="Our price">{{ aed($p->wooPrice()) }}</td>
@foreach($competitors as $c)@php($l=$p->links->where('competitor_id',$c->id)->where('is_enabled',true)->first())
<td class="n" data-label="{{ $c->name }}">@if($l)@if($l->last_effective_price !== null){{ \App\Support\Money::fmt($l->last_effective_price,0) }}@if($l->last_availability==='out_of_stock')<div class="small mute">out of stock</div>@endif
 @if(! in_array($l->match_status,['verified','high_confidence']))<div class="small" style="color:var(--warn)">check match</div>@endif
 @else<span class="mute small">{{ $l->last_error ? 'error' : 'not checked yet' }}</span>@endif @else<span class="mute">-</span>@endif</td>@endforeach
<td class="n" data-label="Suggested">{{ aed($p->recommendation?->recommended_price) }}</td>
<td data-label="Status">@include('partials-status',['s'=>$p->recommendation->status ?? 'Not calculated'])</td></tr>
@empty<tr><td colspan="{{ 4+$competitors->count() }}" class="mute">No tracked products yet. Use "Add products" to pick them from WooCommerce.</td></tr>@endforelse
</table></div>
@endsection
