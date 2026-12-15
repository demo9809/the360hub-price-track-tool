@extends('layouts.app')
@section('heading','Products')
@section('sub', $products->count().' tracked '.\Illuminate\Support\Str::plural('product', $products->count()).'. Competitor cells show the price and how far it is from ours.')
@section('actions')
@if(auth()->user()->canManage())
<form method="post" action="{{ route('products.sync') }}">@csrf<button class="btn">@include('partials-icon',['n'=>'refresh'])Refresh our prices</button></form>
<a class="btn btn-solid no-underline" href="{{ route('products.add') }}">@include('partials-icon',['n'=>'plus'])Add products</a>
@endif
@endsection
@section('content')
<form method="get" class="mb-4 grid grid-cols-2 gap-2 lg:flex lg:flex-wrap lg:items-center">
  <input name="q" value="{{ request('q') }}" placeholder="Search name or SKU" class="inp col-span-2 lg:w-72" aria-label="Search name or SKU">
  <select name="category" class="inp lg:w-48" aria-label="Category" onchange="this.form.submit()"><option value="">All categories</option>@foreach($categories as $c)<option @selected(request('category')===$c)>{{ $c }}</option>@endforeach</select>
  <select name="status" class="inp lg:w-56" aria-label="Status" onchange="this.form.submit()"><option value="">Any status</option>@foreach($statuses as $s)<option @selected(request('status')===$s)>{{ $s }}</option>@endforeach</select>
  <label class="col-span-2 flex min-h-11 items-center gap-2 text-sm lg:col-auto"><input type="checkbox" name="filter" value="no_links" @checked(request('filter')==='no_links') onchange="this.form.submit()">Without a competitor link</label>
  <button class="btn col-span-2 lg:col-auto">Apply</button>
  @if(request()->hasAny(['q','category','status','filter']))<a href="{{ route('products.index') }}" class="text-sm text-muted">Clear</a>@endif
</form>

@php($num0 = fn($v) => \App\Support\Money::fmt($v, 0))
{{-- Phones and small tablets: one card per product --}}
<ul class="panel divide-y divide-line-2 md:hidden">
@forelse($products as $p)
  @php($ours = $p->wooPrice() !== null ? (float) $p->wooPrice() : null)
  <li><a href="{{ route('products.show',$p) }}" class="block px-4 py-3 no-underline">
    <span class="block text-sm font-medium leading-snug">{{ $p->name }}</span>
    <span class="mt-1 flex items-center justify-between gap-2"><span class="num text-sm">{{ aed($p->wooPrice()) }}</span>@include('partials-status',['s'=>$p->recommendation->status ?? 'Not calculated'])</span>
    <span class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
    @foreach($competitors as $c)@php($l=$p->links->where('competitor_id',$c->id)->where('is_enabled',true)->first())
      @if($l && $l->last_effective_price !== null && $ours)@php($dl = ((float)$l->last_effective_price - $ours) / $ours * 100)
        <span><span class="text-muted">{{ $c->name }}</span> <span class="num">{{ $num0($l->last_effective_price) }}</span> <span class="num {{ $dl < -0.05 ? 'text-bad' : ($dl > 0.05 ? 'text-ok' : 'text-muted') }}">{{ $dl > 0 ? '+' : '' }}{{ number_format($dl, 1) }}%</span></span>
      @endif
    @endforeach
    @if($p->links->isEmpty())<span class="text-warn">No competitor links</span>@endif
    </span></a></li>
@empty<li class="px-4 py-10 text-center text-sm text-muted">No tracked products match.</li>@endforelse
</ul>

{{-- Tablets and desktops: one row per product --}}
<div class="panel hidden overflow-x-auto md:block">
<table class="table-x">
<thead><tr><th>Product</th><th class="r">Our price</th>@foreach($competitors as $c)<th class="r">{{ $c->name }}</th>@endforeach<th class="r">Suggested</th><th>Status</th></tr></thead>
<tbody>
@forelse($products as $p)
@php($ours = $p->wooPrice() !== null ? (float) $p->wooPrice() : null)
<tr class="hover:bg-wash">
  <td class="max-w-80"><a href="{{ route('products.show',$p) }}" class="font-medium no-underline hover:underline">{{ $p->name }}</a><div class="text-xs text-muted">{{ $p->category }}{{ $p->sku ? ' / '.$p->sku : '' }}</div></td>
  <td class="r num whitespace-nowrap">{{ $num0($p->wooPrice()) }}</td>
  @foreach($competitors as $c)@php($l=$p->links->where('competitor_id',$c->id)->where('is_enabled',true)->first())
  <td class="r whitespace-nowrap">
    @if($l)
      @if($l->last_effective_price !== null)
        <span class="num">{{ $num0($l->last_effective_price) }}</span>
        @if($ours)@php($dl = ((float)$l->last_effective_price - $ours) / $ours * 100)<div class="num text-xs {{ $dl < -0.05 ? 'text-bad' : ($dl > 0.05 ? 'text-ok' : 'text-muted') }}">{{ $dl > 0 ? '+' : '' }}{{ number_format($dl, 1) }}%</div>@endif
        @if($l->last_availability==='out_of_stock')<div class="text-xs text-muted">out of stock</div>@endif
        @if(! in_array($l->match_status,['verified','high_confidence']))<div class="text-xs text-warn">check match</div>@endif
      @else<span class="text-xs text-muted">{{ $l->last_error ? 'error' : 'not checked yet' }}</span>@endif
    @else<span class="text-faint">-</span>@endif
  </td>@endforeach
  <td class="r num whitespace-nowrap">{{ $num0($p->recommendation?->recommended_price) }}</td>
  <td>@include('partials-status',['s'=>$p->recommendation->status ?? 'Not calculated'])</td>
</tr>
@empty<tr><td colspan="{{ 4+$competitors->count() }}" class="py-10 text-center text-muted">No tracked products match. Use "Add products" to pick them from WooCommerce.</td></tr>@endforelse
</tbody></table></div>
@endsection
