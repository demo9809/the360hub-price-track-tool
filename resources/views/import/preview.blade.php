@extends('layouts.app')
@section('heading','Import preview')
@section('content')
@foreach(($batch->result['notes'] ?? []) as $n)<div class="hint">{{ $n }}</div>@endforeach
@if($batch->status==='committed')<div class="flash ok">This file was already imported.</div>@endif
<form method="post" action="{{ route('import.commit',$batch) }}">@csrf
<div class="card row"><b>{{ count($batch->rows) }} rows in {{ $batch->original_filename }}.</b><span class="mute small">Edit any address below before importing. Untick a row to skip it.</span>
@if($batch->status!=='committed')<button class="btn primary right">Import selected rows</button>@endif</div>
<div class="card" style="padding:0;overflow-x:auto"><table>
<tr><th>Use</th><th>#</th><th>Product</th><th>The360Hub link</th>@foreach($competitors as $c)@if(array_key_exists($c->id, $batch->rows[0]['links'] ?? []))<th>{{ $c->name }}</th>@endif @endforeach<th>Notes</th></tr>
@foreach($batch->rows as $i=>$row)
<tr><td><input type="checkbox" name="rows[{{ $i }}][include]" value="1" @checked(empty($row['errors']))></td><td class="small">{{ $row['row'] }}</td>
<td style="min-width:220px"><input name="rows[{{ $i }}][name]" value="{{ $row['name'] }}" style="width:100%"><div class="small mute">{{ $row['category'] }}</div></td>
<td><input name="rows[{{ $i }}][thehub_url]" value="{{ $row['thehub_url'] }}" style="width:200px"></td>
@foreach($competitors as $c)@if(array_key_exists($c->id, $row['links']))@php($st=$row['link_status'][$c->id] ?? 'none')
<td><input name="rows[{{ $i }}][links][{{ $c->id }}]" value="{{ $row['links'][$c->id] }}" placeholder="no link" style="width:180px;{{ in_array($st,['invalid','wrong_site','duplicate'])?'border-color:var(--bad)':($st==='exists'?'border-color:var(--warn)':'') }}"><div class="small {{ $st==='ok'?'':'mute' }}">{{ ['ok'=>'ok','none'=>'','invalid'=>'invalid address','wrong_site'=>'wrong site','duplicate'=>'duplicate','exists'=>'already added'][$st] ?? '' }}</div></td>@endif @endforeach
<td class="small" style="min-width:200px">@foreach($row['errors'] as $e)<div style="color:var(--bad)">{{ $e }}</div>@endforeach @foreach($row['warnings'] as $w)<div style="color:var(--warn)">{{ $w }}</div>@endforeach</td></tr>
@endforeach</table></div></form>
@endsection
