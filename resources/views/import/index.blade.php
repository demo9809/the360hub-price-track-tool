@extends('layouts.app')
@section('heading','Import competitor links')
@section('content')
<div class="card"><p style="margin-top:0">Upload your spreadsheet (<b>PRODUCT - Competitor Links.xlsx</b> or a CSV). You will see a preview first and nothing is added until you press Import.</p>
<ul class="small mute"><li>Columns needed: <b>Product Name</b>, <b>Product Link (the360hub)</b>, and one column per competitor named like the competitor (for example VIRGIN, ECITY, JUMBO). A Category column is optional.</li>
<li>"Not found" means no link. Nothing is made up.</li><li>Columns for competitors that are not set up here (for example SHARAF DG) are ignored.</li>
<li>Each The360Hub link is looked up in WooCommerce by its address, so only the products in the file are added. Connect WooCommerce first.</li></ul>
<form method="post" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="row">@csrf<input type="file" name="file" accept=".xlsx,.csv" required><button class="btn primary">Upload and preview</button></form>
@error('file')<div class="err">{{ $message }}</div>@enderror</div>
<div class="card"><h3>Earlier imports</h3><table>@forelse($batches as $b)<tr><td>{{ dt($b->created_at) }}</td><td>{{ $b->original_filename }}</td><td>{{ $b->status }}</td><td class="small">@if($b->status==='committed'){{ $b->result['products'] ?? 0 }} products, {{ $b->result['links'] ?? 0 }} links @else<a href="{{ route('import.preview',$b) }}">open preview</a>@endif</td></tr>@empty<tr><td class="mute">None yet.</td></tr>@endforelse</table></div>
@endsection
