@extends('layouts.app')
@section('heading','Price updates sent to WooCommerce')
@section('content')
<div class="card" style="padding:0;overflow-x:auto"><table><tr><th>When</th><th>Product</th><th class="n">Old</th><th class="n">New</th><th>By</th><th>Result</th><th>Details</th></tr>
@forelse($logs as $l)<tr><td class="small">{{ dt($l->created_at) }}</td><td><a href="{{ route('products.show',$l->product_id) }}">{{ $l->product->name }}</a></td><td class="n">{{ aed($l->old_price) }}</td><td class="n">{{ aed($l->new_price) }}</td><td>{{ $l->user->name ?? '-' }}</td>
<td><span class="pill {{ $l->status==='success'?'ok':($l->status==='blocked'?'warn':'bad') }}">{{ $l->status }}</span></td>
<td class="small"><details><summary>checks</summary>@foreach($l->safety_checks ?? [] as $c)<div>{{ $c['passed']?'&#10003;':'&#10007;' }} {{ $c['label'] }}@if(!$c['passed']) <span class="mute">{{ $c['message'] }}</span>@endif</div>@endforeach
@if($l->reason)<div>Reason: {{ $l->reason }}</div>@endif @if($l->status!=='success')<div>{{ $l->response_body }}</div>@endif</details></td></tr>
@empty<tr><td colspan="7" class="mute">No prices have been sent yet.</td></tr>@endforelse</table></div>
{{ $logs->links() }}
@endsection
