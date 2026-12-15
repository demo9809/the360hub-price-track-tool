@extends('layouts.app')
@section('heading','Activity log')
@section('sub','Who did what, newest first.')
@section('content')
<div class="panel overflow-x-auto"><table class="table-x"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead><tbody>
@foreach($logs as $l)<tr><td class="num text-xs whitespace-nowrap">{{ dt($l->created_at) }}</td><td>{{ $l->user->name ?? 'system' }}</td><td>{{ str_replace('_',' ',$l->event) }}{{ $l->subject_type ? ' ('.$l->subject_type.' #'.$l->subject_id.')' : '' }}</td><td class="num max-w-md break-words text-xs text-muted">{{ $l->properties ? json_encode($l->properties, JSON_UNESCAPED_SLASHES) : '' }}</td></tr>@endforeach</tbody></table></div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
