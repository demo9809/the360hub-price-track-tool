@extends('layouts.app')
@section('heading','Import competitor links')
@section('sub','Upload your spreadsheet. You will see a preview first, and nothing is added until you press Import.')
@section('content')
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
<section class="panel">
  <form method="post" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="px-4 py-4">@csrf
    <label class="lbl" for="imp-f">Excel (.xlsx) or CSV file</label>
    <input id="imp-f" type="file" name="file" accept=".xlsx,.csv" required class="inp h-auto py-2 file:mr-3 file:rounded-xs file:border-0 file:bg-ink file:px-3 file:py-1.5 file:text-sm file:text-white">
    @error('file')<p class="err">{{ $message }}</p>@enderror
    <button class="btn btn-solid mt-4">Upload and preview</button>
  </form>
  <ul class="list-disc space-y-1 border-t border-line px-4 py-4 pl-8 text-sm text-muted">
    <li>Columns needed: <b class="text-ink">Product Name</b>, <b class="text-ink">Product Link (the360hub)</b>, and one column per competitor named like the competitor (for example VIRGIN, ECITY, JUMBO). A Category column is optional.</li>
    <li>"Not found" means no link. Nothing is made up.</li>
    <li>Columns for competitors that are not set up here are ignored.</li>
    <li>Each The360Hub link is looked up in WooCommerce by its address, so only the products in the file are added. Connect WooCommerce first.</li>
  </ul>
</section>
<section class="panel"><div class="border-b border-line px-4 py-3"><h2 class="text-base">Earlier imports</h2></div>
<ul class="divide-y divide-line-2">@forelse($batches as $b)<li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm"><span><span class="num text-xs text-muted">{{ dt($b->created_at) }}</span><br>{{ $b->original_filename }}</span>
<span class="text-xs">@if($b->status==='committed'){{ $b->result['products'] ?? 0 }} products, {{ $b->result['links'] ?? 0 }} links @else<a href="{{ route('import.preview',$b) }}">Open preview</a> ({{ $b->status }})@endif</span></li>@empty<li class="px-4 py-8 text-center text-sm text-muted">None yet.</li>@endforelse</ul></section>
</div>
@endsection
