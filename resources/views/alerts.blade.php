@extends('layouts.app')
@section('heading','Alerts')
@section('content')
<div class="card row"><form method="post" action="{{ route('alerts.read-all') }}">@csrf<button class="btn sm">Mark all as read</button></form></div>
<div class="card" style="padding:0"><table>
@forelse($alerts as $a)<tr style="{{ $a->read_at ? 'opacity:.6' : '' }}"><td><span class="pill {{ $a->severity==='high'?'bad':($a->severity==='medium'?'warn':'info') }}">{{ $a->severity }}</span></td>
<td>{{ $a->title }}@if($a->body)<div class="small mute">{{ $a->body }}</div>@endif @if($a->product)<a class="small" href="{{ route('products.show',$a->product_id) }}">open product</a>@endif</td>
<td class="small">{{ dt($a->last_seen_at) }}@if($a->occurrences>1)<div class="mute">x{{ $a->occurrences }}</div>@endif @if($a->resolved_at)<div class="mute">resolved</div>@endif</td>
<td class="n">@if(!$a->read_at)<form method="post" action="{{ route('alerts.read',$a) }}">@csrf<button class="btn sm">Read</button></form>@endif</td></tr>
@empty<tr><td class="mute">No alerts.</td></tr>@endforelse</table></div>
@endsection
