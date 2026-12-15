@extends('layouts.app')
@section('heading','Overview')
@section('content')
@if(! app(\App\Services\Woo\WooClient::class)->configured())
<div class="hint"><b>First step:</b> connect your store. Go to <a href="{{ route('settings') }}">Settings</a>, enter the WooCommerce address and API keys, then use <a href="{{ route('products.add') }}">Add products</a> to pick the products you want to track.</div>
@endif
@if(app(\App\Services\Settings::class)->bool('publish.emergency_stop'))
<div class="flash error"><b>Emergency stop is ON.</b> No price can be sent to WooCommerce. Turn it off in Settings when ready.</div>
@endif
<div class="grid g4" style="margin-bottom:16px">
  <div class="kpi"><b>{{ $tracked }}</b><span>Tracked products</span></div>
  <div class="kpi"><b>{{ $links }}</b><span>Active competitor links</span></div>
  <div class="kpi {{ $byStatus->get('Profit at Risk') ? 'alert' : '' }}"><b>{{ $byStatus->get('Profit at Risk', 0) }}</b><span>Profit at risk</span></div>
  <div class="kpi"><b>{{ $actionable->count() }}</b><span>Price changes suggested</span></div>
  <div class="kpi"><b>{{ $review }}</b><span>Links to check ("needs review")</span></div>
  <div class="kpi"><b>{{ $staleCost }}</b><span>Supplier costs to update</span></div>
  <div class="kpi"><b>{{ $failing }}</b><span>Links failing</span></div>
  <div class="kpi"><b>{{ $noLinks }}</b><span>Products with no competitor link</span></div>
</div>
<div class="grid g2">
  <div class="card"><h3>Needs your decision <small><a href="{{ route('recommendations') }}">see all</a></small></h3>
  @forelse($actionable as $r)
    <div class="row" style="padding:6px 0;border-bottom:1px solid #f0f2f5">
      <div style="flex:1"><a href="{{ route('products.show',$r->product) }}">{{ $r->product->name }}</a><div class="small mute">{{ aed($r->current_price) }} now, suggested {{ aed($r->recommended_price) }}</div></div>
      @include('partials-status',['s'=>$r->status])
    </div>
  @empty <p class="mute">Nothing needs a price change right now.</p> @endforelse
  </div>
  <div class="card"><h3>Alerts <small><a href="{{ route('alerts') }}">see all</a></small></h3>
  @forelse($alerts as $a)<div style="padding:6px 0;border-bottom:1px solid #f0f2f5"><span class="pill {{ $a->severity==='high'?'bad':($a->severity==='medium'?'warn':'info') }}">{{ $a->severity }}</span> {{ $a->title }}<div class="small mute">{{ ago($a->last_seen_at) }}</div></div>
  @empty <p class="mute">No new alerts.</p> @endforelse
  </div>
  <div class="card"><h3>Recent competitor changes</h3>
  @forelse($changes as $h)<div style="padding:6px 0;border-bottom:1px solid #f0f2f5" class="small"><b>{{ $h->link->competitor->name }}</b>: <a href="{{ route('products.show',$h->link->product_id) }}">{{ $h->link->product->name }}</a><br>
    {{ str_replace('_',' ',$h->change_type) }}: {{ $h->previous_effective_price ? aed($h->previous_effective_price).' to ' : '' }}{{ aed($h->effective_price) }} <span class="mute">({{ ago($h->checked_at) }})</span></div>
  @empty <p class="mute">No changes recorded yet.</p> @endforelse
  </div>
  <div class="card"><h3>Competitors</h3>
  <table><tr><th>Name</th><th>Status</th><th class="n">Links</th><th>Last good check</th></tr>
  @foreach($competitors as $c)<tr><td>{{ $c->name }}</td><td><span class="pill {{ !$c->is_enabled?'':($c->health_status==='healthy'?'ok':($c->health_status==='blocked'?'bad':'warn')) }}">{{ $c->is_enabled ? $c->health_status : 'off' }}</span></td><td class="n">{{ $c->links_count }}</td><td class="small">{{ ago($c->last_success_at) }}</td></tr>@endforeach
  </table></div>
</div>
@endsection
