<!doctype html>
<html lang="en">
<head>
@include('partials-head')
<title>@yield('title', trim($__env->yieldContent('heading')) ?: 'Desk') | {{ config('app.name') }}</title>
</head>
<body class="min-h-dvh pb-[calc(4rem+env(safe-area-inset-bottom))] md:pb-0">
@php($unread = \App\Models\Alert::whereNull('resolved_at')->whereNull('read_at')->count())
@php($me = auth()->user())
@php($on = fn($r) => request()->routeIs($r))
@php($tabs = [['Desk','dashboard','dashboard','inbox'],['Products','products.index','products.*','box'],['Competitors','competitors','competitors','store'],['Alerts','alerts','alerts','bell']])
@php($menuLinks = array_values(array_filter([
  ['Price updates sent', route('price-updates'), true],
  ['Import links from Excel', route('import'), $me->canManage()],
  ['Add products', route('products.add'), $me->canManage()],
  ['Settings', route('settings'), true],
  ['Users', route('users'), $me->isAdmin()],
  ['Activity log', route('activity'), $me->isAdmin()],
  ['Download Excel', route('export.comparison','xlsx'), true],
  ['Download CSV', route('export.comparison','csv'), true],
], fn($l) => $l[2])))
@php($pages = array_merge(array_map(fn($t) => ['label'=>$t[0],'href'=>route($t[1])], $tabs), array_map(fn($l) => ['label'=>$l[0],'href'=>$l[1]], $menuLinks)))

<header class="sticky top-0 z-30 border-b border-line bg-card">
  <div class="mx-auto flex h-14 max-w-[1400px] items-center gap-3 px-4 lg:px-6">
    <a href="{{ route('dashboard') }}" class="flex items-baseline gap-2 no-underline" aria-label="Price Desk home">
      <span class="num text-base font-medium tracking-tight">360</span><span class="text-sm font-semibold">Price Desk</span>
    </a>
    <nav class="ml-6 hidden h-14 items-stretch gap-6 md:flex" aria-label="Main">
      @foreach($tabs as [$label,$route,$match,$ic])
        <a href="{{ route($route) }}" class="tab h-14! {{ $on($match) ? 'tab-on' : '' }}" @if($on($match)) aria-current="page" @endif>{{ $label }}@if($route==='alerts' && $unread)<span class="num ml-1.5 rounded-xs bg-bad px-1 text-[11px] leading-4 text-white">{{ $unread }}</span>@endif</a>
      @endforeach
    </nav>
    <div class="ml-auto flex items-center gap-2">
      <button type="button" class="btn" x-data @click="$dispatch('open-palette')" aria-label="Search products and pages">
        @include('partials-icon',['n'=>'search'])<span class="hidden text-muted lg:inline">Search</span><kbd class="num hidden rounded-xs border border-line px-1 text-[11px] text-faint lg:inline">Ctrl K</kbd>
      </button>
      @if($me->canManage())
      <button type="button" class="btn btn-solid" x-data @click="$dispatch('check-now')" title="Check every competitor link now">
        @include('partials-icon',['n'=>'refresh'])<span class="hidden sm:inline">Check prices now</span>
      </button>
      @endif
      <div class="relative hidden md:block" x-data="{o:false}" @keydown.escape.window="o=false">
        <button type="button" class="btn" @click="o=!o" :aria-expanded="o" aria-haspopup="menu" aria-label="Account and more">
          <span class="flex size-5 items-center justify-center rounded-xs bg-ink text-[11px] font-semibold text-white">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
          @include('partials-icon',['n'=>'dots'])
        </button>
        <div class="menu right-0 mt-1" x-show="o" x-cloak @click.outside="o=false" role="menu">
          <p class="border-b border-line-2 px-2.5 py-2 text-sm"><b class="font-semibold">{{ $me->name }}</b><br><span class="text-xs text-muted">{{ \App\Models\User::ROLES[$me->role] ?? $me->role }} / {{ $me->email }}</span></p>
          @foreach($menuLinks as $l)<a href="{{ $l[1] }}" role="menuitem">{{ $l[0] }}</a>@endforeach
          <form method="post" action="{{ route('logout') }}" class="rule mt-1 pt-1">@csrf<button role="menuitem">Log out</button></form>
        </div>
      </div>
    </div>
  </div>
</header>

<main class="mx-auto max-w-[1400px] px-4 py-5 lg:px-6">
  @if(session('ok'))<p class="mb-4 border-l-2 border-ok bg-ok-bg px-3 py-2 text-sm" role="status">{{ session('ok') }}</p>@endif
  @if(session('error'))<p class="mb-4 border-l-2 border-bad bg-bad-bg px-3 py-2 text-sm" role="alert">{{ session('error') }}</p>@endif
  @if(session('import_messages'))<div class="panel mb-4 p-4"><h3 class="text-sm">Import notes</h3><ul class="mt-1 list-disc pl-5 text-sm text-muted">@foreach(session('import_messages') as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
  @hasSection('heading')
  <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div>
      @yield('back')
      <h1 class="text-xl">@yield('heading')</h1>
      @hasSection('sub')<p class="mt-0.5 max-w-2xl text-sm text-muted">@yield('sub')</p>@endif
    </div>
    <div class="flex flex-wrap items-center gap-2">@yield('actions')</div>
  </div>
  @endif
  @yield('content')
</main>

{{-- Phone: bottom tab bar --}}
<div x-data="{more:false}" class="md:hidden" @keydown.escape.window="more=false">
  <nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-line bg-card pb-[env(safe-area-inset-bottom)]" aria-label="Main">
    @foreach($tabs as [$label,$route,$match,$ic])
      <a href="{{ route($route) }}" class="relative flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium no-underline {{ $on($match) ? 'text-ink' : 'text-muted' }}" @if($on($match)) aria-current="page" @endif>
        @if($on($match))<span class="absolute inset-x-4 top-0 h-0.5 bg-ink"></span>@endif
        @include('partials-icon',['n'=>$ic]){{ $label }}
        @if($route==='alerts' && $unread)<span class="num absolute top-2 right-[calc(50%-1.4rem)] rounded-xs bg-bad px-1 text-[10px] leading-4 text-white">{{ $unread }}</span>@endif
      </a>
    @endforeach
    <button type="button" class="flex h-16 cursor-pointer flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted" @click="more=true" aria-haspopup="dialog">@include('partials-icon',['n'=>'dots'])More</button>
  </nav>
  <div x-show="more" x-cloak class="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label="More">
    <div class="absolute inset-0 bg-ink/45" @click="more=false"></div>
    <div class="absolute inset-x-0 bottom-0 max-h-[85dvh] overflow-y-auto rounded-t-md border-t border-line bg-card p-3 pb-[calc(1rem+env(safe-area-inset-bottom))]">
      <p class="px-2 pt-1 pb-2 text-sm"><b>{{ $me->name }}</b> <span class="text-xs text-muted">{{ \App\Models\User::ROLES[$me->role] ?? $me->role }}</span></p>
      <div class="menu static! w-full! border-0! p-0! shadow-none!">
        @foreach($menuLinks as $l)<a href="{{ $l[1] }}">{{ $l[0] }}</a>@endforeach
        <form method="post" action="{{ route('logout') }}" class="rule mt-1 pt-1">@csrf<button>Log out</button></form>
      </div>
      <button type="button" class="btn mt-3 w-full" @click="more=false">Close</button>
    </div>
  </div>
</div>

{{-- Search (Ctrl K or /) --}}
<div x-data='palette(@json($pages), @json(route("search")))' x-cloak
     @open-palette.window="show()"
     @keydown.window="if(($event.metaKey||$event.ctrlKey)&&$event.key.toLowerCase()==='k'){$event.preventDefault();show()} else if($event.key==='/'&&!['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)){$event.preventDefault();show()}">
  <div x-show="open" class="fixed inset-0 z-50 flex items-start justify-center p-3 pt-[10dvh]" role="dialog" aria-modal="true" aria-label="Search" @keydown.escape.window="hide()">
    <div class="absolute inset-0 bg-ink/45" @click="hide()"></div>
    <div class="panel relative w-full max-w-xl overflow-hidden shadow-[0_16px_48px_-12px_rgb(16_19_23/.35)]">
      <div class="flex items-center gap-2 border-b border-line px-3">
        @include('partials-icon',['n'=>'search'])
        <input x-ref="q" x-model="q" @input="find()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()" class="h-12 w-full bg-transparent text-base outline-none placeholder:text-faint" placeholder="Find a product or jump to a page" autocomplete="off" aria-label="Search">
        <button type="button" class="btn btn-sm" @click="hide()">Esc</button>
      </div>
      <ul class="max-h-[50dvh] overflow-y-auto p-1">
        <template x-for="(it,n) in items" :key="it.href+n">
          <li><a :href="it.href" class="flex min-h-11 items-baseline justify-between gap-3 rounded-sm px-2.5 py-2 no-underline" :class="n===i ? 'bg-wash' : ''" @mouseenter="i=n">
            <span class="truncate text-sm" x-text="it.label"></span><span class="shrink-0 text-xs text-muted" x-text="it.sub"></span>
          </a></li>
        </template>
        <li x-show="!items.length" class="px-3 py-6 text-center text-sm text-muted">Nothing found.</li>
      </ul>
    </div>
  </div>
</div>

@if($me->canManage())
<div x-data="checkNow({{ json_encode(route('check.batch')) }})" @check-now.window="start()">
  <dialog x-ref="dlg" @close="closed()" class="m-auto w-[min(92vw,26rem)] rounded-md border border-line bg-card p-0 text-ink">
    <div class="p-5">
      <h2 class="text-base">Checking competitor prices</h2>
      <p class="mt-1 min-h-5 text-sm text-muted" x-text="text" aria-live="polite"></p>
      <div class="mt-4 h-1.5 overflow-hidden rounded-xs bg-line-2"><div class="h-full bg-ink transition-[width] duration-300" :class="pct===null ? 'w-1/3 animate-pulse' : ''" :style="pct!==null ? 'width:'+pct+'%' : ''"></div></div>
      <p class="num mt-2 min-h-5 text-sm" x-text="count"></p>
      <p class="mt-4 text-xs text-muted">One page per competitor at a time, with a pause between requests, so the sites are not overloaded. Closing this window stops the run. Prices already checked are saved.</p>
      <div class="mt-5 flex justify-end gap-2">
        <button class="btn" type="button" x-show="running" @click="stop()">Stop</button>
        <button class="btn btn-solid" type="button" x-show="finished" @click="done()">Show the new prices</button>
      </div>
    </div>
  </dialog>
</div>
@endif
</body>
</html>
