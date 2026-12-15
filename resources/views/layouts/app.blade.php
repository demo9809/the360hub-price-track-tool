<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title', 'Price Intelligence') | {{ config('app.name') }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@php($unread = \App\Models\Alert::whereNull('resolved_at')->whereNull('read_at')->count())
@php($nav = fn($r) => request()->routeIs($r) ? 'on' : '')
<div class="shell">
<nav class="side">
  <h1>The360Hub<small>Price Intelligence</small></h1>
  <a class="{{ $nav('dashboard') }}" href="{{ route('dashboard') }}">Overview</a>
  <a class="{{ $nav('products.*') }}" href="{{ route('products.index') }}">Products</a>
  <a class="{{ $nav('recommendations') }}" href="{{ route('recommendations') }}">Recommendations</a>
  <a class="{{ $nav('price-updates') }}" href="{{ route('price-updates') }}">Price updates</a>
  <a class="{{ $nav('alerts') }}" href="{{ route('alerts') }}">Alerts @if($unread)<span class="badge">{{ $unread }}</span>@endif</a>
  <div class="sep">Setup</div>
  <a class="{{ $nav('competitors') }}" href="{{ route('competitors') }}">Competitors</a>
  @if(auth()->user()->canManage())<a class="{{ $nav('import*') }}" href="{{ route('import') }}">Import links</a>@endif
  <a class="{{ $nav('settings') }}" href="{{ route('settings') }}">Settings</a>
  @if(auth()->user()->isAdmin())
  <a class="{{ $nav('users') }}" href="{{ route('users') }}">Users</a>
  <a class="{{ $nav('activity') }}" href="{{ route('activity') }}">Activity log</a>
  @endif
  <div class="sep">Reports</div>
  <a href="{{ route('export.comparison', 'xlsx') }}">Download Excel</a>
  <a href="{{ route('export.comparison', 'csv') }}">Download CSV</a>
</nav>
<main class="main">
  <div class="top">
    <h2>@yield('heading')</h2>
    <div class="who">{{ auth()->user()->name }} ({{ \App\Models\User::ROLES[auth()->user()->role] ?? auth()->user()->role }})
      <form class="inline" method="post" action="{{ route('logout') }}">@csrf <button class="btn sm">Log out</button></form></div>
  </div>
  @if(session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
  @if(session('error'))<div class="flash error">{{ session('error') }}</div>@endif
  @if(session('import_messages'))<div class="card"><h3>Import notes</h3><ul>@foreach(session('import_messages') as $m)<li class="small">{{ $m }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
</div>
</body>
</html>
