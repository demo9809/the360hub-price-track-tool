@extends('layouts.app')
@section('title','Desk')
@section('content')
@php($mgr = auth()->user()->canManage())
@php($steps = [
  ['Connect your store', 'Add the WooCommerce address and API keys.', $setup['woo'], route('settings').'#woo', 'Open settings'],
  ['Pick products to track', 'Search your store and choose only the products you want to watch.', $setup['products'], route('products.add'), 'Add products'],
  ['Add competitor links', 'Import your Excel sheet or paste links on each product.', $setup['links'], route('import'), 'Import links'],
  ['Enter supplier costs', 'The minimum safe price cannot be worked out without them.', $setup['costs'], $setup['products'] ? route('products.index') : route('products.add'), 'Open products'],
])
@php($todo = collect($steps)->search(fn($s) => ! $s[2]))
@php($filters = ['actionable'=>'Needs action','attention'=>'Attention','all'=>'All'])

@if($stop)<p class="mb-4 border-l-2 border-bad bg-bad-bg px-3 py-2 text-sm"><b>Emergency stop is on.</b> No price can be sent to WooCommerce. Turn it off in <a href="{{ route('settings') }}#publish">Settings</a> when you are ready.</p>@endif

@if($mgr && $todo !== false)
<section class="panel mb-5" aria-label="Getting started">
  <div class="border-b border-line px-4 py-3"><h2 class="text-sm">Getting started</h2></div>
  <ol class="grid divide-y divide-line-2 md:grid-cols-4 md:divide-x md:divide-y-0">
    @foreach($steps as $i => [$t, $d, $done, $href, $cta])
    <li class="{{ $done ? 'hidden md:flex' : 'flex' }} flex-col gap-1 px-4 py-3 {{ $done ? 'text-muted' : '' }}">
      <p class="flex items-center gap-2 text-sm font-medium"><span class="num flex size-5 shrink-0 items-center justify-center rounded-xs border text-xs {{ $done ? 'border-ok bg-ok text-white' : ($i === $todo ? 'border-ink bg-ink text-white' : 'border-line') }}">@if($done)@include('partials-icon',['n'=>'check'])@else{{ $i + 1 }}@endif</span>{{ $t }}</p>
      <p class="text-xs text-muted">{{ $d }}</p>
      @if(! $done && $i === $todo)<a href="{{ $href }}" class="btn btn-sm btn-solid mt-1 self-start no-underline">{{ $cta }}</a>@endif
    </li>
    @endforeach
  </ol>
</section>
@endif

<div class="mb-5 flex gap-x-1 overflow-x-auto border-y border-line-2 py-2 text-sm whitespace-nowrap" aria-label="Summary">
  @php($bits = [
    [$stats['tracked'], 'tracked', route('products.index'), false],
    [$counts['actionable'], 'need a price decision', route('dashboard',['show'=>'actionable']), $counts['actionable'] > 0],
    [$stats['risk'], 'profit at risk', route('dashboard',['show'=>'attention']), $stats['risk'] > 0, 'text-bad'],
    [$stats['review'], 'matches to confirm', route('products.index'), $stats['review'] > 0, 'text-warn'],
    [$stats['failing'], 'links failing', route('competitors'), $stats['failing'] > 0, 'text-warn'],
    [$stats['noLinks'], 'without a link', route('products.index',['filter'=>'no_links']), $stats['noLinks'] > 0],
  ])
  @foreach($bits as $b)
    <a href="{{ $b[2] }}" class="flex items-baseline gap-1.5 px-3 no-underline first:pl-0 {{ ! $loop->last ? 'border-r border-line-2' : '' }}"><b class="num text-base font-medium {{ ($b[3] ?? false) ? ($b[4] ?? '') : 'text-ink' }}">{{ $b[0] }}</b><span class="text-muted">{{ $b[1] }}</span></a>
  @endforeach
</div>

<div class="grid items-start gap-5 lg:grid-cols-[21rem_minmax(0,1fr)]">
  <aside class="{{ $explicit ? 'hidden lg:block' : '' }} lg:sticky lg:top-[4.5rem] lg:max-h-[calc(100dvh-5.5rem)] lg:overflow-y-auto" aria-label="Queue">
    <div class="mb-2 flex gap-4 border-b border-line">
      @foreach($filters as $k => $label)
        <a href="{{ route('dashboard',['show'=>$k]) }}" class="tab {{ $show===$k ? 'tab-on' : '' }}" @if($show===$k) aria-current="true" @endif>{{ $label }} <span class="num ml-1.5 text-xs text-faint">{{ $counts[$k] }}</span></a>
      @endforeach
    </div>
    <ul class="panel divide-y divide-line-2 overflow-hidden">
      @forelse($queue as $p)
        @php($r = $p->recommendation)
        @php($now = $p->wooPrice())
        @php($d = ($r && $r->recommended_price !== null && $now && (float)$now > 0) ? ((float)$r->recommended_price - (float)$now) / (float)$now * 100 : null)
        <li>
          <a href="{{ route('dashboard',['show'=>$show,'p'=>$p->id]) }}" class="block min-h-11 border-l-2 px-3.5 py-3 no-underline hover:bg-wash {{ $selected && $selected->id === $p->id ? 'border-ink bg-wash lg:bg-wash' : 'border-transparent' }}" @if($selected && $selected->id === $p->id) aria-current="true" @endif>
            <span class="line-clamp-2 text-sm font-medium leading-snug">{{ $p->name }}</span>
            <span class="mt-1.5 flex items-center justify-between gap-2">
              <span class="num text-xs text-muted">{{ \App\Support\Money::fmt($now, 0) }} @if($r && $r->recommended_price !== null)<span aria-label="to">&rarr;</span> <span class="text-ink">{{ \App\Support\Money::fmt($r->recommended_price, 0) }}</span>@endif @if($d !== null && abs($d) >= 0.05)<span class="{{ $d < 0 ? 'text-bad' : 'text-ok' }}">{{ $d > 0 ? '+' : '' }}{{ number_format($d, 1) }}%</span>@endif</span>
              @include('partials-status',['s'=>$r->status ?? 'Not calculated'])
            </span>
          </a>
        </li>
      @empty
        <li class="px-4 py-8 text-center text-sm text-muted">@if($counts['all'] === 0)No products yet.@elseif($show==='actionable')Nothing needs a price change right now.@else Nothing here.@endif</li>
      @endforelse
    </ul>

    @if($changes->count())
    <h2 class="mt-6 mb-2 text-sm">Recent market moves</h2>
    <ul class="panel divide-y divide-line-2">
      @foreach($changes as $h)
      <li class="px-3.5 py-2.5 text-xs"><a href="{{ route('dashboard',['p'=>$h->link->product_id]) }}" class="text-sm no-underline hover:underline">{{ \Illuminate\Support\Str::limit($h->link->product->name, 46) }}</a>
        <p class="mt-0.5 text-muted"><b class="font-medium text-ink">{{ $h->link->competitor->name }}</b> / {{ str_replace('_',' ',$h->change_type) }} <span class="num">{{ $h->previous_effective_price ? \App\Support\Money::fmt($h->previous_effective_price,0).' to ' : '' }}{{ \App\Support\Money::fmt($h->effective_price,0) }}</span> / {{ ago($h->checked_at) }}</p></li>
      @endforeach
    </ul>
    @endif
  </aside>

  <div class="{{ $explicit ? '' : 'hidden lg:block' }} panel min-w-0">
    @if($work)
      <p class="border-b border-line px-4 py-2 lg:hidden"><a href="{{ route('dashboard',['show'=>$show]) }}" class="inline-flex items-center gap-1 text-sm no-underline">@include('partials-icon',['n'=>'back'])Back to the list</a></p>
      @include('products._workspace', $work)
    @else
      <div class="px-6 py-16 text-center">
        <p class="text-base font-medium">Pick a product to see its price position.</p>
        <p class="mx-auto mt-1 max-w-sm text-sm text-muted">The list on the left holds the products that need a decision. Add the products you want to watch to get started.</p>
        @if($mgr)<a href="{{ route('products.add') }}" class="btn btn-solid mt-4 no-underline">Add products</a>@endif
      </div>
    @endif
  </div>
</div>
@endsection
