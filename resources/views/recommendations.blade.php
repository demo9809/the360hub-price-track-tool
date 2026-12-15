@extends('layouts.app')
@section('heading','Price recommendations')
@section('content')
<div class="card row"><span class="mute">Show:</span>
@foreach(['actionable'=>'Changes to review','attention'=>'Needs attention','all'=>'All products'] as $k=>$l)<a class="btn sm {{ $show===$k?'primary':'' }}" href="?show={{ $k }}">{{ $l }}</a>@endforeach
<span class="small mute right">Nothing is sent to WooCommerce until you approve it on the product page.</span></div>
<div class="card flush"><table class="stack">
<tr><th>Product</th><th class="n">Now</th><th class="n">Suggested</th><th class="n">Minimum safe</th><th class="n">Market median</th><th>Status</th><th>Why</th></tr>
@forelse($recs as $r)
<tr><td class="first"><a href="{{ route('products.show',$r->product) }}">{{ $r->product->name }}</a></td><td class="n" data-label="Now">{{ aed($r->current_price) }}</td>
<td class="n" data-label="Suggested"><b>{{ aed($r->recommended_price) }}</b></td>
<td class="n" data-label="Minimum safe">@if(auth()->user()->canManage()){{ aed($r->minimum_price) }}@else<span class="mute">hidden</span>@endif</td>
<td class="n" data-label="Market median">{{ aed($r->market_median) }}<div class="small mute">{{ $r->eligible_count }} competitors</div></td>
<td data-label="Status">@include('partials-status',['s'=>$r->status])</td><td class="small" style="max-width:380px">{{ $r->explanation }}</td></tr>
@empty<tr><td colspan="7" class="mute">Nothing to show here.</td></tr>@endforelse
</table></div>
@endsection
