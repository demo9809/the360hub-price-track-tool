@extends('layouts.app')
@section('heading','Activity log')
@section('content')
<div class="card" style="padding:0;overflow-x:auto"><table><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr>
@foreach($logs as $l)<tr><td class="small">{{ dt($l->created_at) }}</td><td>{{ $l->user->name ?? 'system' }}</td><td>{{ str_replace('_',' ',$l->event) }}{{ $l->subject_type ? ' ('.$l->subject_type.' #'.$l->subject_id.')' : '' }}</td><td class="small mute">{{ $l->properties ? json_encode($l->properties, JSON_UNESCAPED_SLASHES) : '' }}</td></tr>@endforeach</table></div>
{{ $logs->links() }}
@endsection
