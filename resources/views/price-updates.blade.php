@extends('layouts.app')
@section('heading','Price updates sent to WooCommerce')
@section('sub','Every attempt is recorded here and cannot be edited, including the ones that were blocked.')
@section('content')
<div class="panel overflow-x-auto"><table class="table-x"><thead><tr><th>When</th><th>Product</th><th class="r">Old</th><th class="r">New</th><th>By</th><th>Result</th><th>Safety checks</th></tr></thead><tbody>
@forelse($logs as $l)<tr><td class="num text-xs whitespace-nowrap">{{ dt($l->created_at) }}</td><td><a href="{{ route('products.show',$l->product_id) }}">{{ $l->product->name }}</a></td><td class="r num">{{ aed($l->old_price) }}</td><td class="r num">{{ aed($l->new_price) }}</td><td>{{ $l->user->name ?? '-' }}</td>
<td><span class="chip {{ $l->status==='success'?'chip-ok':($l->status==='blocked'?'chip-warn':'chip-bad') }}">{{ $l->status }}</span></td>
<td class="text-xs"><details><summary class="text-muted underline decoration-line">View checks</summary><ul class="mt-1 space-y-0.5">@foreach($l->safety_checks ?? [] as $c)<li><span class="{{ $c['passed']?'text-ok':'text-bad' }}">{{ $c['passed']?'Pass':'Fail' }}</span> {{ $c['label'] }}@if(!$c['passed']) <span class="text-muted">{{ $c['message'] }}</span>@endif</li>@endforeach</ul>
@if($l->reason)<p class="mt-1">Reason: {{ $l->reason }}</p>@endif @if($l->status!=='success')<p class="mt-1 text-muted">{{ $l->response_body }}</p>@endif</details></td></tr>
@empty<tr><td colspan="7" class="py-10 text-center text-muted">No prices have been sent yet.</td></tr>@endforelse</tbody></table></div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
