@extends('layouts.app')
@section('heading','Settings')
@section('content')
@php
$ro = $canEdit ? '' : 'disabled';
$sections = ['woo'=>'Store connection','pricing'=>'Pricing rules','monitoring'=>'Price checking','publish'=>'Publishing safety','alerts'=>'Alerts'];
$f = fn($label, $name, $key, $type = 'text', $hint = '') => '<div><label class="lbl" for="f-'.e($name).'">'.e($label).'</label><input id="f-'.e($name).'" name="'.e($name).'" type="'.$type.'" value="'.e($v[$key] ?? '').'" class="inp num" '.$ro.'>'.($hint ? '<p class="hint">'.e($hint).'</p>' : '').'</div>';
$cb = fn($label, $name, $key) => '<label class="flex min-h-11 items-start gap-2.5 text-sm md:min-h-0"><input type="checkbox" name="'.e($name).'" value="1" '.(($v[$key] ?? false) ? 'checked' : '').' '.$ro.' class="mt-0.5"><span>'.$label.'</span></label>';
@endphp
@if(! $canEdit)<p class="mb-4 border-l-2 border-warn bg-warn-bg px-3 py-2 text-sm">Only an administrator can change settings. You can see the current values.</p>@endif
@if($errors->any())<p class="mb-4 border-l-2 border-bad bg-bad-bg px-3 py-2 text-sm">{{ $errors->first() }}</p>@endif

<div x-data="{t: (location.hash.slice(1) in {{ json_encode($sections) }}) ? location.hash.slice(1) : 'woo'}" @hashchange.window="if (location.hash.slice(1) in {{ json_encode($sections) }}) t = location.hash.slice(1)" class="grid items-start gap-6 lg:grid-cols-[13rem_minmax(0,1fr)]">
  <nav class="-mx-4 flex gap-1 overflow-x-auto border-b border-line px-4 lg:mx-0 lg:flex-col lg:gap-0 lg:border-0 lg:px-0" aria-label="Settings sections">
    @foreach($sections as $k => $label)
      <a href="#{{ $k }}" @click="t='{{ $k }}'" class="tab lg:h-9! lg:justify-start lg:border-b-0 lg:border-l-2 lg:px-3" :class="t==='{{ $k }}' ? 'tab-on' : ''">{{ $label }}</a>
    @endforeach
  </nav>

  <div class="min-w-0 max-w-3xl">
    <section x-show="t==='woo'" class="panel" aria-labelledby="h-woo">
      <div class="border-b border-line px-5 py-4"><h2 id="h-woo" class="text-base">Store connection</h2>
        <p class="mt-1 text-sm text-muted">In WordPress open WooCommerce, Settings, Advanced, REST API, then Add key. Choose <b>Read/Write</b> to allow publishing prices, or <b>Read</b> to only look. Keys are stored encrypted and never shown again.</p></div>
      <form method="post" action="{{ route('settings.save','woo') }}" class="grid gap-4 px-5 py-5 sm:grid-cols-2">@csrf
        <div class="sm:col-span-2"><label class="lbl" for="f-woo_url">Store address (https://...)</label><input id="f-woo_url" name="woo_url" value="{{ old('woo_url',$v['woo.url']) }}" class="inp" {{ $ro }}></div>
        <div><label class="lbl" for="f-ck">Consumer key {{ $wooKeysSet ? '(saved)' : '' }}</label><input id="f-ck" name="woo_consumer_key" placeholder="{{ $wooKeysSet ? 'leave empty to keep' : 'ck_...' }}" autocomplete="off" class="inp num" {{ $ro }}></div>
        <div><label class="lbl" for="f-cs">Consumer secret {{ $wooKeysSet ? '(saved)' : '' }}</label><input id="f-cs" name="woo_consumer_secret" type="password" placeholder="{{ $wooKeysSet ? 'leave empty to keep' : 'cs_...' }}" autocomplete="new-password" class="inp num" {{ $ro }}></div>
        @if($canEdit)<div class="flex flex-wrap gap-2 sm:col-span-2"><button class="btn btn-solid">Save connection</button><button class="btn" form="test-woo">Test connection</button></div>@endif
      </form>
      @if($canEdit)<form id="test-woo" method="post" action="{{ route('settings.test-woo') }}">@csrf</form>@endif
    </section>

    <section x-show="t==='pricing'" x-cloak class="panel" aria-labelledby="h-pricing">
      <div class="border-b border-line px-5 py-4"><h2 id="h-pricing" class="text-base">Pricing rules</h2>
        <p class="mt-1 text-sm text-muted">These starting values are examples, so change them to your real numbers. The minimum safe price comes from the supplier cost, these fees and your minimum profit or margin. Whichever is higher wins.</p></div>
      <form method="post" action="{{ route('settings.save','pricing') }}" class="px-5 pt-5">@csrf
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="lbl" for="f-ps">Default strategy</label><select id="f-ps" name="pricing_strategy" class="inp" {{ $ro }}>@foreach($strategies as $k=>$l)<option value="{{ $k }}" @selected($v['pricing.strategy']===$k)>{{ $l }}</option>@endforeach</select></div>
          {!! $f('Undercut amount (AED, for "slightly below median")','pricing_undercut_amount','pricing.undercut_amount') !!}
          {!! $f('Premium over median (%)','pricing_premium_percent','pricing.premium_percent') !!}
          {!! $f('Fixed profit amount (AED)','pricing_fixed_profit_amount','pricing.fixed_profit_amount') !!}
          {!! $f('Target margin','pricing_target_margin','pricing.target_margin','text','0.08 means 8% of the selling price') !!}
          {!! $f('Minimum profit per sale (AED)','pricing_min_profit','pricing.min_profit') !!}
          {!! $f('Payment fee','pricing_fee_rate','pricing.fee_rate','text','0.025 means 2.5% of the price') !!}
          {!! $f('Fixed payment fee per order (AED)','pricing_fee_fixed','pricing.fee_fixed') !!}
          {!! $f('Delivery cost per order (AED)','pricing_delivery_cost','pricing.delivery_cost') !!}
          {!! $f('VAT rate','pricing_vat_rate','pricing.vat_rate') !!}
          {!! $f('Round prices to nearest (AED, 0 = no rounding)','pricing_rounding_step','pricing.rounding_step') !!}
          {!! $f('"Close enough" band (AED)','pricing_tolerance_amount','pricing.tolerance_amount') !!}
          {!! $f('Competitors needed for a market price','pricing_min_competitors','pricing.min_competitors','number') !!}
          {!! $f('Supplier cost counts as old after (days)','pricing_cost_max_age_days','pricing.cost_max_age_days','number') !!}
          {!! $f('Never go below this price (AED, optional)','pricing_price_floor','pricing.price_floor') !!}
          {!! $f('Never go above this price (AED, optional)','pricing_price_ceiling','pricing.price_ceiling') !!}
        </div>
        <div class="mt-5 space-y-2.5">
          {!! $cb('Our selling prices include VAT but supplier costs do not','pricing_prices_include_vat','pricing.prices_include_vat') !!}
          {!! $cb('Ignore competitor promotions (use their normal price)','pricing_use_regular_price','pricing.use_regular_price') !!}
          {!! $cb('Use matches the system is confident about, without a person verifying each one','pricing_accept_high_confidence','pricing.accept_high_confidence') !!}
        </div>
        @if($canEdit)<div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] -mx-5 mt-5 border-t border-line bg-card px-5 py-3 md:bottom-0"><button class="btn btn-solid">Save pricing rules</button></div>@else<div class="pb-5"></div>@endif
      </form>
    </section>

    <section x-show="t==='monitoring'" x-cloak class="panel" aria-labelledby="h-mon">
      <div class="border-b border-line px-5 py-4"><h2 id="h-mon" class="text-base">Price checking</h2>
        <p class="mt-1 text-sm text-muted">How often each competitor is checked is set on the Competitors page (default every 6 hours).</p></div>
      <form method="post" action="{{ route('settings.save','monitoring') }}" class="grid gap-4 px-5 py-5 sm:grid-cols-2">@csrf
        <div class="sm:col-span-2">{!! $cb('Automatic checking is on','monitoring_enabled','monitoring.enabled') !!}</div>
        {!! $f('A competitor price counts as fresh for (hours)','monitoring_fresh_hours','monitoring.fresh_hours','number') !!}
        {!! $f('Request timeout (seconds)','monitoring_request_timeout','monitoring.request_timeout','number') !!}
        {!! $f('Pause a site after it blocks us, for (hours)','monitoring_block_cooldown_hours','monitoring.block_cooldown_hours','number') !!}
        {!! $f('Hold a price that jumps by more than (%)','monitoring_suspect_change_percent','monitoring.suspect_change_percent') !!}
        @if($canEdit)<div class="sm:col-span-2"><button class="btn btn-solid">Save</button></div>@endif
      </form>
    </section>

    <section x-show="t==='publish'" x-cloak class="panel" aria-labelledby="h-pub">
      <div class="border-b border-line px-5 py-4"><h2 id="h-pub" class="text-base">Publishing safety</h2>
        <p class="mt-1 text-sm text-muted">Prices are only ever sent when a person presses "Approve and publish". There is no automatic publishing.</p></div>
      <form method="post" action="{{ route('settings.save','publish') }}" class="grid gap-4 px-5 py-5 sm:grid-cols-2">@csrf
        {!! $f('Largest allowed price increase (%)','publish_max_increase_percent','publish.max_increase_percent') !!}
        {!! $f('Largest allowed price decrease (%)','publish_max_decrease_percent','publish.max_decrease_percent') !!}
        <div class="sm:col-span-2">{!! $cb('<b>Emergency stop:</b> block every price update to WooCommerce','publish_emergency_stop','publish.emergency_stop') !!}</div>
        @if($canEdit)<div class="sm:col-span-2"><button class="btn btn-solid">Save</button></div>@endif
      </form>
    </section>

    <section x-show="t==='alerts'" x-cloak class="panel" aria-labelledby="h-al">
      <div class="border-b border-line px-5 py-4"><h2 id="h-al" class="text-base">Alerts</h2></div>
      <form method="post" action="{{ route('settings.save','alerts') }}" class="grid gap-4 px-5 py-5 sm:grid-cols-2">@csrf
        {!! $f('Alert when a competitor moves by at least (AED)','alerts_change_amount','alerts.change_amount') !!}
        {!! $f('...or by at least (%)','alerts_change_percent','alerts.change_percent') !!}
        {!! $f('Alert after this many failed checks in a row','alerts_failure_threshold','alerts.failure_threshold','number') !!}
        <div class="sm:col-span-2">{!! $f('Also email alerts to','alerts_email_to','alerts.email_to','text','Comma separated. Needs the mail settings in the server .env file.') !!}</div>
        @if($canEdit)<div class="sm:col-span-2"><button class="btn btn-solid">Save</button></div>@endif
      </form>
    </section>
  </div>
</div>
@endsection
