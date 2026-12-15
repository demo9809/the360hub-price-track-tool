@extends('layouts.app')
@section('heading','Competitors')
@section('sub','Prices are checked politely: the monitor says who it is, follows each site\'s robots.txt, waits between requests, and stops if a site asks for a bot check. It never tries to get around a block.')
@section('content')
@php($mgr = auth()->user()->canManage())
<div class="space-y-3">
@foreach($competitors as $c)
@php($tone = ! $c->is_enabled ? '' : ($c->health_status==='healthy' ? 'chip-ok' : ($c->health_status==='blocked' ? 'chip-bad' : 'chip-warn')))
<section class="panel" x-data="{open:false}">
  <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
    <h2 class="text-base">{{ $c->name }}</h2>
    <span class="chip {{ $tone }}">{{ $c->is_enabled ? $c->health_status : 'off' }}</span>
    <p class="text-xs text-muted"><span class="num">{{ $c->links_count }}</span> active links / last good check {{ ago($c->last_success_at) }} @if($c->isPaused()) / paused until <span class="num">{{ dt($c->paused_until) }}</span>@endif</p>
    @if($mgr)<button type="button" class="btn btn-sm ml-auto" @click="open=!open" :aria-expanded="open">Edit</button>@endif
  </div>
  @if($mgr)
  <form method="post" action="{{ route('competitors.update',$c) }}" x-show="open" x-cloak class="grid gap-4 border-t border-line px-4 py-4 sm:grid-cols-2 lg:grid-cols-3">@csrf
    <div><label class="lbl" for="n{{ $c->id }}">Name</label><input id="n{{ $c->id }}" name="name" value="{{ $c->name }}" required class="inp"></div>
    <div><label class="lbl" for="u{{ $c->id }}">Website</label><input id="u{{ $c->id }}" name="base_url" value="{{ $c->base_url }}" required class="inp"></div>
    <div><label class="lbl" for="d{{ $c->id }}">How prices are read</label><select id="d{{ $c->id }}" name="driver" class="inp">@foreach($drivers as $k=>$l)<option value="{{ $k }}" @selected($c->driver===$k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="lbl" for="ci{{ $c->id }}">Check every (minutes)</label><input id="ci{{ $c->id }}" name="check_interval_minutes" type="number" value="{{ $c->check_interval_minutes }}" min="15" class="inp num"></div>
    <div><label class="lbl" for="mi{{ $c->id }}">Seconds between requests</label><input id="mi{{ $c->id }}" name="min_request_interval_seconds" type="number" value="{{ $c->min_request_interval_seconds }}" min="2" class="inp num"></div>
    <div><label class="lbl" for="cu{{ $c->id }}">Currency</label><input id="cu{{ $c->id }}" name="currency" value="{{ $c->currency }}" maxlength="3" class="inp num"></div>
    <div class="space-y-2 sm:col-span-2 lg:col-span-3">
      <label class="flex min-h-11 items-center gap-2 text-sm md:min-h-0"><input type="checkbox" name="is_enabled" value="1" @checked($c->is_enabled)>Monitoring on</label>
      <label class="flex min-h-11 items-center gap-2 text-sm md:min-h-0"><input type="checkbox" name="include_in_pricing" value="1" @checked($c->include_in_pricing)>Use in price suggestions</label>
      <label class="flex min-h-11 items-center gap-2 text-sm md:min-h-0"><input type="checkbox" name="resume" value="1">Clear the pause or block status</label>
    </div>
    <div class="sm:col-span-2 lg:col-span-3"><button class="btn btn-solid">Save</button></div>
  </form>
  @endif
</section>
@endforeach
</div>
@if($mgr)
<section class="panel mt-6 max-w-5xl"><div class="border-b border-line px-4 py-3"><h2 class="text-base">Add a competitor</h2></div>
<form method="post" action="{{ route('competitors.store') }}" class="grid gap-4 px-4 py-4 sm:grid-cols-2 lg:grid-cols-3">@csrf
<div><label class="lbl" for="an">Name</label><input id="an" name="name" required class="inp"></div>
<div><label class="lbl" for="au">Website (https://...)</label><input id="au" name="base_url" type="url" required class="inp"></div>
<div><label class="lbl" for="ad">How prices are read</label><select id="ad" name="driver" class="inp">@foreach($drivers as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
<div><label class="lbl" for="ai">Check every (minutes)</label><input id="ai" name="check_interval_minutes" type="number" value="360" min="15" class="inp num"></div>
<div><label class="lbl" for="am">Seconds between requests</label><input id="am" name="min_request_interval_seconds" type="number" value="8" min="2" class="inp num"></div>
<div><label class="lbl" for="ac">Currency</label><input id="ac" name="currency" value="AED" maxlength="3" class="inp num"></div>
<div class="sm:col-span-2 lg:col-span-3"><button class="btn btn-solid">Add competitor</button></div></form>
<p class="border-t border-line px-4 py-3 text-xs text-muted">Use "Shopify store" for sites built on Shopify (their addresses contain /products/...). Use "Page structured data" for most other shops. If a site blocks automated checks, choose "Manual entry only" and type prices by hand on the product page.</p></section>
@endif
@endsection
