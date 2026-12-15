@extends('layouts.app')
@section('heading','Competitors')
@section('content')
<div class="hint">Each competitor has its own reader. Prices are checked politely: the monitor identifies itself, follows the site's robots.txt, waits between requests, and stops if the site asks for a bot check. It never tries to get around a block.</div>
@foreach($competitors as $c)
<div class="card"><div class="row"><h3 style="margin:0">{{ $c->name }}</h3>
<span class="pill {{ !$c->is_enabled?'':($c->health_status==='healthy'?'ok':($c->health_status==='blocked'?'bad':'warn')) }}">{{ $c->is_enabled ? $c->health_status : 'off' }}</span>
<span class="mute small">{{ $c->links_count }} active links | last good check {{ ago($c->last_success_at) }} @if($c->isPaused()) | paused until {{ dt($c->paused_until) }}@endif</span></div>
@if(auth()->user()->canManage())
<details style="margin-top:8px"><summary>Edit</summary>
<form method="post" action="{{ route('competitors.update',$c) }}" class="form" style="margin-top:10px">@csrf
<div><label>Name</label><input name="name" value="{{ $c->name }}" required></div>
<div><label>Website</label><input name="base_url" value="{{ $c->base_url }}" required></div>
<div><label>How prices are read</label><select name="driver">@foreach($drivers as $k=>$l)<option value="{{ $k }}" @selected($c->driver===$k)>{{ $l }}</option>@endforeach</select></div>
<div><label>Check every (minutes)</label><input name="check_interval_minutes" type="number" value="{{ $c->check_interval_minutes }}" min="15"></div>
<div><label>Seconds between requests</label><input name="min_request_interval_seconds" type="number" value="{{ $c->min_request_interval_seconds }}" min="2"></div>
<div><label>Currency</label><input name="currency" value="{{ $c->currency }}" maxlength="3"></div>
<div class="row"><input type="checkbox" name="is_enabled" value="1" @checked($c->is_enabled) id="e{{ $c->id }}"><label style="margin:0" for="e{{ $c->id }}">Monitoring on</label></div>
<div class="row"><input type="checkbox" name="include_in_pricing" value="1" @checked($c->include_in_pricing) id="i{{ $c->id }}"><label style="margin:0" for="i{{ $c->id }}">Use in price recommendations</label></div>
<div class="row"><input type="checkbox" name="resume" value="1" id="r{{ $c->id }}"><label style="margin:0" for="r{{ $c->id }}">Clear pause / block status</label></div>
<div class="full"><button class="btn primary">Save</button></div></form></details>
@endif
</div>
@endforeach
@if(auth()->user()->canManage())
<div class="card"><h3>Add a competitor</h3>
<form method="post" action="{{ route('competitors.store') }}" class="form">@csrf
<div><label>Name</label><input name="name" required></div><div><label>Website (https://...)</label><input name="base_url" type="url" required></div>
<div><label>How prices are read</label><select name="driver">@foreach($drivers as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
<div><label>Check every (minutes)</label><input name="check_interval_minutes" type="number" value="360" min="15"></div>
<div><label>Seconds between requests</label><input name="min_request_interval_seconds" type="number" value="8" min="2"></div>
<div><label>Currency</label><input name="currency" value="AED" maxlength="3"></div>
<div><button class="btn primary">Add competitor</button></div></form>
<p class="small mute">Use "Shopify store" for sites built on Shopify (their web address contains /products/...). Use "Page structured data" for most other shops. If a site blocks automated checks, choose "Manual entry only" and type prices by hand on the product page.</p></div>
@endif
@endsection
