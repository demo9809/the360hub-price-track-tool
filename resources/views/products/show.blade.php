@extends('layouts.app')
@section('heading', $product->name)
@section('content')
@php($mgr = auth()->user()->canManage())
@php($inp = $rec->inputs ?? [])
@php($usedMap = collect($inp['links'] ?? [])->keyBy('link_id'))
<div class="row" style="margin-bottom:14px">
  <span class="mute small">{{ $product->category }}{{ $product->sku ? ' | SKU '.$product->sku : '' }} | {{ $product->source === 'woo' ? 'WooCommerce #'.$product->woo_product_id.($product->woo_variation_id ? ' / variation '.$product->woo_variation_id : '') : 'Manual product' }}</span>
  @if($product->permalink)<a class="small" target="_blank" rel="noopener" href="{{ $product->permalink }}">view on store</a>@endif
  @if($mgr)<span class="right row">
    <form method="post" action="{{ route('products.check',$product) }}">@csrf<button class="btn sm">Check all competitor prices now</button></form>
    <form method="post" action="{{ route('products.untrack',$product) }}" onsubmit="return confirm('Stop tracking this product? History is kept.')">@csrf<button class="btn sm danger">Stop tracking</button></form></span>@endif
</div>

<div class="card">
  <div class="pricebox">
    <div><span>Our price now</span><div class="big">{{ aed($product->wooPrice()) }}</div>@if($product->hasSale())<span>on sale (regular {{ aed($product->woo_regular_price) }})</span>@endif</div>
    <div><span>Suggested price</span><div class="big">{{ aed($rec?->recommended_price) }}</div></div>
    @if($mgr)<div><span>Minimum safe price</span><div class="big">{{ aed($rec?->minimum_price) }}</div></div>
    <div><span>Profit at suggested</span><div class="big">{{ aed($rec?->expected_profit) }}</div>@if($rec?->expected_margin !== null)<span>{{ rtrim(rtrim(number_format($rec->expected_margin*100,2),'0'),'.') }}% margin</span>@endif</div>@endif
    <div><span>Market lowest / median</span><div class="big">{{ aed($rec?->market_lowest) }} / {{ aed($rec?->market_median) }}</div><span>{{ $rec?->eligible_count ?? 0 }} usable competitors</span></div>
    <div><span>Status</span><div style="margin-top:6px">@include('partials-status',['s'=>$rec->status ?? 'Not calculated'])</div>
      @foreach(($rec?->tags ?? []) as $t)<span class="pill info">{{ $t }}</span> @endforeach</div>
  </div>
  @if($rec)<div class="explain">{{ $rec->explanation }}@foreach(($rec->warnings ?? []) as $w)<div class="small" style="color:var(--warn)">{{ $w }}</div>@endforeach</div>
  <div class="small mute">Worked out {{ ago($rec->calculated_at) }} using strategy "{{ \App\Services\Pricing\PricingEngine::STRATEGIES[$rec->strategy] ?? $rec->strategy }}".</div>@endif

  @if($mgr && $rec && $rec->recommended_price !== null && $product->source==='woo')
  <form method="post" action="{{ route('publish',$product) }}" class="row" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--line)">@csrf
    <input type="hidden" name="recommendation_id" value="{{ $rec->id }}">
    <div><label>Price to send to WooCommerce (AED)</label><input name="price" type="number" step="0.01" value="{{ old('price', $rec->recommended_price) }}" required></div>
    <div style="flex:1;min-width:180px"><label>Note (optional)</label><input name="note" style="width:100%" maxlength="500"></div>
    <div style="align-self:flex-end"><button class="btn primary" onclick="return confirm('Send this price to your live WooCommerce store?')">Approve and publish</button></div>
    @if(auth()->user()->isAdmin())<details style="width:100%"><summary>Administrator override</summary><div class="row" style="margin-top:6px"><input type="checkbox" name="override" value="1" id="ov"><label for="ov" style="margin:0">Publish even if a safety check fails</label><input name="reason" placeholder="Reason (required)" style="min-width:260px"></div></details>@endif
  </form>
  @if(session('blocked_checks'))<div style="margin-top:10px">@foreach(session('blocked_checks') as $c)<div class="small">{!! $c['passed']?'<span style="color:var(--ok)">&#10003;</span>':'<span style="color:var(--bad)">&#10007;</span>' !!} {{ $c['label'] }}@if(!$c['passed']) <span class="mute">{{ $c['message'] }}</span>@endif</div>@endforeach</div>@endif
  <form method="post" action="{{ route('dismiss',$product) }}" style="margin-top:8px">@csrf<button class="btn sm">Reject this suggestion</button></form>
  @endif
</div>

<div class="card"><h3>Competitor prices</h3>
<div style="overflow-x:auto"><table>
<tr><th>Competitor</th><th class="n">Price</th><th>Stock</th><th>Match</th><th>Used in pricing</th><th>Last check</th>@if($mgr)<th></th>@endif</tr>
@forelse($product->links as $l)
@php($u = $usedMap->get($l->id))
<tr style="{{ $l->is_enabled ? '' : 'opacity:.55' }}">
 <td><b>{{ $l->competitor->name }}</b><div class="small"><a href="{{ $l->url }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($l->last_title ?: $l->url, 60) }}</a></div></td>
 <td class="n">{{ aed($l->last_effective_price) }}@if($l->last_sale_price)<div class="small mute">was {{ aed($l->last_regular_price) }}</div>@endif @if($l->last_source==='manual')<div class="small mute">typed by hand</div>@endif</td>
 <td>{{ ['in_stock'=>'In stock','out_of_stock'=>'Out of stock','preorder'=>'Pre-order','unknown'=>'Unknown'][$l->last_availability] ?? '-' }}</td>
 <td><span class="pill {{ ['verified'=>'ok','high_confidence'=>'ok','needs_review'=>'warn','mismatched'=>'bad'][$l->match_status] ?? '' }}">{{ \App\Models\CompetitorLink::MATCH[$l->match_status] ?? $l->match_status }}</span>@if($l->match_notes)<div class="small mute" style="max-width:260px">{{ $l->match_notes }}</div>@endif</td>
 <td class="small">{!! $u ? ($u['used'] ? '<span style="color:var(--ok)">Yes</span>' : e('No: '.$u['reason'])) : '-' !!}</td>
 <td class="small">{{ ago($l->last_checked_at) }}<div>@if($l->last_status && $l->last_status!=='ok')<span style="color:var(--bad)">{{ str_replace('_',' ',$l->last_status) }}</span>@elseif($l->last_status==='ok')<span style="color:var(--ok)">ok</span>@endif</div>@if($l->last_error)<div class="mute" style="max-width:240px">{{ $l->last_error }}</div>@endif
   @if($l->last_is_suspect && $mgr)<form method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="confirm_suspect" value="1"><button class="btn sm">Price is right, use it</button></form>@endif</td>
 @if($mgr)<td class="n" style="white-space:nowrap">
   <form class="inline" method="post" action="{{ route('links.check',$l) }}">@csrf<button class="btn sm">Check</button></form>
   @if($l->match_status!=='verified')<form class="inline" method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="match_status" value="verified"><button class="btn sm">Verify</button></form>@endif
   @if($l->match_status!=='mismatched')<form class="inline" method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="match_status" value="mismatched"><button class="btn sm danger">Wrong product</button></form>@endif
   <form class="inline" method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="is_enabled" value="{{ $l->is_enabled?0:1 }}"><button class="btn sm">{{ $l->is_enabled?'Pause':'Resume' }}</button></form>
   <details><summary>more</summary>
     <form method="post" action="{{ route('links.manual',$l) }}" class="row" style="margin:6px 0">@csrf<input name="regular" type="number" step="0.01" placeholder="Price" style="width:90px" required><input name="sale" type="number" step="0.01" placeholder="Sale" style="width:80px"><select name="availability"><option value="in_stock">In stock</option><option value="out_of_stock">Out of stock</option></select><button class="btn sm">Enter price by hand</button></form>
     <form method="post" action="{{ route('links.remove',$l) }}" onsubmit="return confirm('Remove this link?')">@csrf<button class="btn sm danger">Remove link</button></form></details></td>@endif
</tr>
@empty<tr><td colspan="7" class="mute">No competitor links yet. Add one below, or use Import links.</td></tr>@endforelse
</table></div>
@if($mgr)
<form method="post" action="{{ route('links.store',$product) }}" class="form" style="margin-top:12px">@csrf
<div><label>Competitor</label><select name="competitor_id">@foreach($competitors as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
<div class="full" style="grid-column:span 2"><label>Product page address on the competitor's site</label><input name="url" type="url" value="{{ old('url') }}" placeholder="https://..." required>@error('url')<div class="err">{{ $message }}</div>@enderror</div>
<div><button class="btn primary">Add link and check</button></div></form>
@endif
</div>

@if($mgr)
<div class="grid g2">
<div class="card"><h3>Supplier cost <small>only managers and admins see this</small></h3>
@php($cc = $product->currentCost)
@if($cc)<p>Latest: <b>{{ aed($cc->total()) }}</b> from {{ $cc->supplier_name }} ({{ aed($cc->purchase_price) }} + shipping {{ aed($cc->shipping_cost) }} + other {{ aed($cc->other_cost) }}), quoted {{ dt($cc->quoted_at,'d M Y') }}, <b>{{ $cc->ageDays() }} days old</b>@if($cc->ageDays() > (int) app(\App\Services\Settings::class)->get('pricing.cost_max_age_days',7)) <span class="pill warn">outdated</span>@endif</p>@else<p class="mute">No cost entered yet. A safe price cannot be calculated without it.</p>@endif
<form method="post" action="{{ route('costs.store',$product) }}" class="form">@csrf
<div><label>Supplier</label><input name="supplier_name" value="{{ old('supplier_name',$cc->supplier_name ?? '') }}" required></div>
<div><label>Purchase price (AED)</label><input name="purchase_price" type="number" step="0.01" required></div>
<div><label>Shipping (AED)</label><input name="shipping_cost" type="number" step="0.01" value="0"></div>
<div><label>Other costs (AED)</label><input name="other_cost" type="number" step="0.01" value="0"></div>
<div><label>Quote date</label><input name="quoted_at" type="date" value="{{ now()->toDateString() }}"></div>
<div><label>Valid until (optional)</label><input name="valid_until" type="date"></div>
<div class="full"><button class="btn primary">Save new cost</button></div></form>
@if($product->costs->count()>1)<details><summary>Cost history</summary><table>@foreach($product->costs as $c)<tr><td>{{ dt($c->quoted_at,'d M Y') }}</td><td>{{ $c->supplier_name }}</td><td class="n">{{ aed($c->total()) }}</td></tr>@endforeach</table></details>@endif
</div>
<div class="card"><h3>Pricing strategy for this product</h3>
<form method="post" action="{{ route('products.strategy',$product) }}" class="form">@csrf
<div><label>Strategy</label><select name="strategy"><option value="">Use the default ({{ \App\Services\Pricing\PricingEngine::STRATEGIES[app(\App\Services\Settings::class)->string('pricing.strategy')] ?? '' }})</option>@foreach($strategies as $k=>$l)<option value="{{ $k }}" @selected($product->strategy===$k)>{{ $l }}</option>@endforeach</select></div>
<div><label>Manual price (only for "Manual price")</label><input name="manual_price" type="number" step="0.01" value="{{ $product->manual_price }}"></div>
<div><button class="btn">Save</button></div></form>
<form method="post" action="{{ route('recalculate',$product) }}" style="margin-top:10px">@csrf<button class="btn sm">Recalculate now</button></form>
</div></div>
@endif

<div class="card"><h3>Recent competitor price history</h3><div style="overflow-x:auto"><table><tr><th>When</th><th>Competitor</th><th class="n">Price</th><th>Change</th><th>Stock</th><th>Source</th></tr>
@forelse($history as $h)@php($lk=$product->links->firstWhere('id',$h->competitor_link_id))<tr><td class="small">{{ dt($h->checked_at) }}</td><td>{{ $lk?->competitor->name }}</td><td class="n">{{ aed($h->effective_price) }}</td><td class="small">{{ str_replace('_',' ',$h->change_type) }}{{ $h->previous_effective_price && $h->change_type!=='first' ? ' (was '.\App\Support\Money::fmt($h->previous_effective_price,0).')' : '' }}</td><td class="small">{{ str_replace('_',' ',$h->availability) }}</td><td class="small">{{ $h->source }}</td></tr>
@empty<tr><td colspan="6" class="mute">Nothing recorded yet.</td></tr>@endforelse</table></div></div>

@if($logs->count())<div class="card"><h3>Price updates sent to WooCommerce</h3><table>@foreach($logs as $l)<tr><td class="small">{{ dt($l->created_at) }}</td><td class="n">{{ aed($l->old_price) }} to {{ aed($l->new_price) }}</td><td>{{ $l->user->name ?? '' }}</td><td><span class="pill {{ $l->status==='success'?'ok':($l->status==='blocked'?'warn':'bad') }}">{{ $l->status }}</span></td></tr>@endforeach</table></div>@endif
@endsection
