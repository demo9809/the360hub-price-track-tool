@extends('layouts.app')
@section('heading','Settings')
@section('content')
@php($ro = $canEdit ? '' : 'disabled')
@if(! $canEdit)<div class="hint">Only an administrator can change settings. You can see the current values.</div>@endif
@if($errors->any())<div class="flash error">{{ $errors->first() }}</div>@endif
<div class="card"><h3>1. WooCommerce connection</h3>
<p class="small mute" style="margin-top:0">In WordPress go to WooCommerce &gt; Settings &gt; Advanced &gt; REST API &gt; Add key. Choose <b>Read/Write</b> to allow publishing prices (use <b>Read</b> if you only want to look). Keys are stored encrypted and are never shown again.</p>
<form method="post" action="{{ route('settings.save','woo') }}" class="form">@csrf
<div class="full"><label>Store address (https://...)</label><input name="woo_url" value="{{ old('woo_url',$v['woo.url']) }}" {{ $ro }}></div>
<div><label>Consumer key {{ $wooKeysSet ? '(saved)' : '' }}</label><input name="woo_consumer_key" placeholder="{{ $wooKeysSet ? 'leave empty to keep' : 'ck_...' }}" autocomplete="off" {{ $ro }}></div>
<div><label>Consumer secret {{ $wooKeysSet ? '(saved)' : '' }}</label><input name="woo_consumer_secret" type="password" placeholder="{{ $wooKeysSet ? 'leave empty to keep' : 'cs_...' }}" autocomplete="new-password" {{ $ro }}></div>
@if($canEdit)<div class="row full"><button class="btn primary">Save</button></div>@endif</form>
@if($canEdit)<form method="post" action="{{ route('settings.test-woo') }}" style="margin-top:8px">@csrf<button class="btn">Test connection</button></form>@endif</div>

<div class="card"><h3>2. Pricing rules</h3>
<p class="small mute" style="margin-top:0">These starting values are examples. Change them to your real numbers. The minimum safe price is worked out from your supplier cost, these fees and your minimum profit or margin. Whichever is higher wins.</p>
<form method="post" action="{{ route('settings.save','pricing') }}" class="form">@csrf
<div><label>Default strategy</label><select name="pricing_strategy" {{ $ro }}>@foreach($strategies as $k=>$l)<option value="{{ $k }}" @selected($v['pricing.strategy']===$k)>{{ $l }}</option>@endforeach</select></div>
<div><label>Undercut amount (AED, for "slightly below median")</label><input name="pricing_undercut_amount" value="{{ $v['pricing.undercut_amount'] }}" {{ $ro }}></div>
<div><label>Premium over median (%)</label><input name="pricing_premium_percent" value="{{ $v['pricing.premium_percent'] }}" {{ $ro }}></div>
<div><label>Fixed profit amount (AED)</label><input name="pricing_fixed_profit_amount" value="{{ $v['pricing.fixed_profit_amount'] }}" {{ $ro }}></div>
<div><label>Target margin (0.08 means 8% of the selling price)</label><input name="pricing_target_margin" value="{{ $v['pricing.target_margin'] }}" {{ $ro }}></div>
<div><label>Minimum profit per sale (AED)</label><input name="pricing_min_profit" value="{{ $v['pricing.min_profit'] }}" {{ $ro }}></div>
<div><label>Payment fee (0.025 means 2.5% of the price)</label><input name="pricing_fee_rate" value="{{ $v['pricing.fee_rate'] }}" {{ $ro }}></div>
<div><label>Fixed payment fee per order (AED)</label><input name="pricing_fee_fixed" value="{{ $v['pricing.fee_fixed'] }}" {{ $ro }}></div>
<div><label>Delivery cost per order (AED)</label><input name="pricing_delivery_cost" value="{{ $v['pricing.delivery_cost'] }}" {{ $ro }}></div>
<div><label>VAT rate</label><input name="pricing_vat_rate" value="{{ $v['pricing.vat_rate'] }}" {{ $ro }}></div>
<div class="row"><input type="checkbox" name="pricing_prices_include_vat" value="1" @checked($v['pricing.prices_include_vat']) {{ $ro }}><label style="margin:0">Our selling prices include VAT but supplier costs do not</label></div>
<div><label>Round prices to nearest (AED, 0 = no rounding)</label><input name="pricing_rounding_step" value="{{ $v['pricing.rounding_step'] }}" {{ $ro }}></div>
<div><label>"Close enough" band (AED)</label><input name="pricing_tolerance_amount" value="{{ $v['pricing.tolerance_amount'] }}" {{ $ro }}></div>
<div><label>Competitors needed for a market price</label><input name="pricing_min_competitors" type="number" value="{{ $v['pricing.min_competitors'] }}" {{ $ro }}></div>
<div><label>Supplier cost counts as old after (days)</label><input name="pricing_cost_max_age_days" type="number" value="{{ $v['pricing.cost_max_age_days'] }}" {{ $ro }}></div>
<div><label>Never go below this price (AED, optional)</label><input name="pricing_price_floor" value="{{ $v['pricing.price_floor'] }}" {{ $ro }}></div>
<div><label>Never go above this price (AED, optional)</label><input name="pricing_price_ceiling" value="{{ $v['pricing.price_ceiling'] }}" {{ $ro }}></div>
<div class="row"><input type="checkbox" name="pricing_use_regular_price" value="1" @checked($v['pricing.use_regular_price']) {{ $ro }}><label style="margin:0">Ignore competitor promotions (use their normal price)</label></div>
<div class="row"><input type="checkbox" name="pricing_accept_high_confidence" value="1" @checked($v['pricing.accept_high_confidence']) {{ $ro }}><label style="margin:0">Use matches the system is confident about, without needing a person to verify each one</label></div>
@if($canEdit)<div class="full"><button class="btn primary">Save pricing rules</button></div>@endif</form></div>

<div class="card"><h3>3. Price checking</h3>
<form method="post" action="{{ route('settings.save','monitoring') }}" class="form">@csrf
<div class="row"><input type="checkbox" name="monitoring_enabled" value="1" @checked($v['monitoring.enabled']) {{ $ro }}><label style="margin:0">Automatic checking is on</label></div>
<div><label>A competitor price counts as fresh for (hours)</label><input name="monitoring_fresh_hours" type="number" value="{{ $v['monitoring.fresh_hours'] }}" {{ $ro }}></div>
<div><label>Request timeout (seconds)</label><input name="monitoring_request_timeout" type="number" value="{{ $v['monitoring.request_timeout'] }}" {{ $ro }}></div>
<div><label>Pause a site after it blocks us, for (hours)</label><input name="monitoring_block_cooldown_hours" type="number" value="{{ $v['monitoring.block_cooldown_hours'] }}" {{ $ro }}></div>
<div><label>Hold a price that jumps by more than (%)</label><input name="monitoring_suspect_change_percent" value="{{ $v['monitoring.suspect_change_percent'] }}" {{ $ro }}></div>
@if($canEdit)<div class="full"><button class="btn primary">Save</button></div>@endif</form>
<p class="small mute">How often each competitor is checked is set per competitor on the Competitors page (default every 6 hours).</p></div>

<div class="card"><h3>4. Publishing safety</h3>
<form method="post" action="{{ route('settings.save','publish') }}" class="form">@csrf
<div><label>Largest allowed price increase (%)</label><input name="publish_max_increase_percent" value="{{ $v['publish.max_increase_percent'] }}" {{ $ro }}></div>
<div><label>Largest allowed price decrease (%)</label><input name="publish_max_decrease_percent" value="{{ $v['publish.max_decrease_percent'] }}" {{ $ro }}></div>
<div class="row"><input type="checkbox" name="publish_emergency_stop" value="1" @checked($v['publish.emergency_stop']) {{ $ro }}><label style="margin:0"><b>Emergency stop:</b> block every price update to WooCommerce</label></div>
@if($canEdit)<div class="full"><button class="btn primary">Save</button></div>@endif</form>
<p class="small mute">Prices are only ever sent when a person presses "Approve and publish". There is no automatic publishing.</p></div>

<div class="card"><h3>5. Alerts</h3>
<form method="post" action="{{ route('settings.save','alerts') }}" class="form">@csrf
<div><label>Alert when a competitor moves by at least (AED)</label><input name="alerts_change_amount" value="{{ $v['alerts.change_amount'] }}" {{ $ro }}></div>
<div><label>...or by at least (%)</label><input name="alerts_change_percent" value="{{ $v['alerts.change_percent'] }}" {{ $ro }}></div>
<div><label>Alert after this many failed checks in a row</label><input name="alerts_failure_threshold" type="number" value="{{ $v['alerts.failure_threshold'] }}" {{ $ro }}></div>
<div class="full"><label>Also email alerts to (comma separated, needs mail settings in the server .env file)</label><input name="alerts_email_to" value="{{ $v['alerts.email_to'] }}" {{ $ro }}></div>
@if($canEdit)<div class="full"><button class="btn primary">Save</button></div>@endif</form></div>
@endsection
