@extends('layouts.app')
@section('heading','Import preview')
@section('sub', count($batch->rows).' rows in '.$batch->original_filename.'. Edit any address before importing. Untick a row to skip it.')
@section('actions')@if($batch->status!=='committed')<button class="btn btn-solid" form="commit">Import selected rows</button>@endif @endsection
@section('content')
@foreach(($batch->result['notes'] ?? []) as $n)<p class="mb-3 border-l-2 border-warn bg-warn-bg px-3 py-2 text-sm">{{ $n }}</p>@endforeach
@if($batch->status==='committed')<p class="mb-3 border-l-2 border-ok bg-ok-bg px-3 py-2 text-sm">This file was already imported.</p>@endif
<form id="commit" method="post" action="{{ route('import.commit',$batch) }}">@csrf
<div class="panel overflow-x-auto"><table class="table-x">
<thead><tr><th>Use</th><th>#</th><th>Product</th><th>The360Hub link</th>@foreach($competitors as $c)@if(array_key_exists($c->id, $batch->rows[0]['links'] ?? []))<th>{{ $c->name }}</th>@endif @endforeach<th>Notes</th></tr></thead><tbody>
@foreach($batch->rows as $i=>$row)
<tr><td><input type="checkbox" name="rows[{{ $i }}][include]" value="1" @checked(empty($row['errors'])) aria-label="Import row {{ $row['row'] }}"></td><td class="num text-xs">{{ $row['row'] }}</td>
<td class="min-w-56"><input name="rows[{{ $i }}][name]" value="{{ $row['name'] }}" class="inp" aria-label="Product name"><div class="mt-0.5 text-xs text-muted">{{ $row['category'] }}</div></td>
<td><input name="rows[{{ $i }}][thehub_url]" value="{{ $row['thehub_url'] }}" class="inp w-52 text-xs" aria-label="The360Hub link"></td>
@foreach($competitors as $c)@if(array_key_exists($c->id, $row['links']))@php($st=$row['link_status'][$c->id] ?? 'none')
<td><input name="rows[{{ $i }}][links][{{ $c->id }}]" value="{{ $row['links'][$c->id] }}" placeholder="no link" class="inp w-44 text-xs {{ in_array($st,['invalid','wrong_site','duplicate'])?'border-bad':($st==='exists'?'border-warn':'') }}" aria-label="{{ $c->name }} link"><div class="mt-0.5 text-xs text-muted">{{ ['ok'=>'ok','none'=>'','invalid'=>'invalid address','wrong_site'=>'wrong site','duplicate'=>'duplicate','exists'=>'already added'][$st] ?? '' }}</div></td>@endif @endforeach
<td class="min-w-48 text-xs">@foreach($row['errors'] as $e)<div class="text-bad">{{ $e }}</div>@endforeach @foreach($row['warnings'] as $w)<div class="text-warn">{{ $w }}</div>@endforeach</td></tr>
@endforeach</tbody></table></div></form>
@endsection
