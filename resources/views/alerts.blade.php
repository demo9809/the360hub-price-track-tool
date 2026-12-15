@extends('layouts.app')
@section('heading','Alerts')
@section('actions')<form method="post" action="{{ route('alerts.read-all') }}">@csrf<button class="btn">Mark all as read</button></form>@endsection
@section('content')
<ul class="panel divide-y divide-line-2">
@forelse($alerts as $a)
<li class="flex items-start gap-3 px-4 py-3 {{ $a->read_at ? 'opacity-60' : '' }}">
  <span class="chip mt-0.5 w-16 shrink-0 {{ $a->severity==='high'?'chip-bad':($a->severity==='medium'?'chip-warn':'chip-info') }}">{{ $a->severity }}</span>
  <div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ $a->title }}</p>@if($a->body)<p class="text-sm text-muted">{{ $a->body }}</p>@endif
    <p class="mt-1 text-xs text-muted"><span class="num">{{ dt($a->last_seen_at) }}</span>@if($a->occurrences>1) / seen {{ $a->occurrences }} times @endif @if($a->resolved_at) / resolved @endif @if($a->product) / <a href="{{ route('products.show',$a->product_id) }}">Open product</a>@endif</p></div>
  @if(!$a->read_at)<form method="post" action="{{ route('alerts.read',$a) }}">@csrf<button class="btn btn-sm">Mark read</button></form>@endif
</li>
@empty<li class="px-4 py-10 text-center text-sm text-muted">No alerts. Anything that needs your attention will show up here.</li>@endforelse
</ul>
@endsection
