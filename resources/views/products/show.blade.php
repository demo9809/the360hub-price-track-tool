@extends('layouts.app')
@section('title', $product->name)
@section('content')
<p class="mb-3"><a href="{{ route('products.index') }}" class="inline-flex items-center gap-1 text-sm text-muted no-underline hover:text-ink">@include('partials-icon',['n'=>'back'])All products</a></p>
<div class="panel">@include('products._workspace')</div>
@endsection
