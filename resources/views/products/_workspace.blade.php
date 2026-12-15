@php
$mgr = auth()->user()->canManage();
$inp = $rec->inputs ?? [];
$usedMap = collect($inp['links'] ?? [])->keyBy('link_id');
$ours = $product->wooPrice();
$canPublish = $mgr && $rec && $rec->recommended_price !== null && $product->source === 'woo';
$calc = ($mgr && $rec && ($inp['cost'] ?? '') !== '') ? [
  'price' => (float) ($rec->recommended_price ?? $ours ?? 0), 'cost' => (float) $inp['cost'] + (float) ($inp['delivery'] ?? 0),
  'fee' => (float) ($inp['fee'] ?? 0), 'feeFixed' => (float) ($inp['feeFixed'] ?? 0), 'vat' => (float) ($inp['vat'] ?? 0),
  'current' => (float) ($ours ?? 0), 'min' => $rec->minimum_price !== null ? (float) $rec->minimum_price : null,
  'suggested' => $rec->recommended_price !== null ? (float) $rec->recommended_price : null,
] : null;
$pct = fn($v, $base) => ($base && (float)$base > 0 && $v !== null) ? ((float)$v - (float)$base) / (float)$base * 100 : null;
$cell = 'px-4 py-3 md:px-5';
@endphp

<article aria-label="{{ $product->name }}">
  {{-- Title --}}
  <header class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-4 py-4 md:px-5">
    <div class="min-w-0">
      <h2 class="text-lg leading-snug">{{ $product->name }}</h2>
      <p class="mt-0.5 text-xs text-muted">{{ $product->category }}{{ $product->sku ? ' / SKU '.$product->sku : '' }} / {{ $product->source === 'woo' ? 'WooCommerce #'.$product->woo_product_id.($product->woo_variation_id ? ' variation '.$product->woo_variation_id : '') : 'Manual product' }}
        @if($product->permalink)<a target="_blank" rel="noopener" href="{{ $product->permalink }}" class="ml-2 inline-flex items-center gap-1">View on store @include('partials-icon',['n'=>'external'])</a>@endif</p>
    </div>
    @if($mgr)
    <div class="flex items-center gap-2" x-data="{o:false}" @keydown.escape.window="o=false">
      <form method="post" action="{{ route('products.check',$product) }}">@csrf<button class="btn btn-sm">@include('partials-icon',['n'=>'refresh'])Check this product</button></form>
      <div class="relative">
        <button type="button" class="btn btn-sm" @click="o=!o" :aria-expanded="o" aria-label="More actions for this product">@include('partials-icon',['n'=>'dots'])</button>
        <div class="menu right-0 mt-1" x-show="o" x-cloak @click.outside="o=false">
          <form method="post" action="{{ route('recalculate',$product) }}">@csrf<button>Recalculate suggestion</button></form>
          <form method="post" action="{{ route('products.untrack',$product) }}" onsubmit="return confirm('Stop tracking this product? History is kept.')">@csrf<button class="text-bad!">Stop tracking</button></form>
        </div>
      </div>
    </div>
    @endif
  </header>

  {{-- Readout --}}
  <dl class="grid grid-cols-2 divide-x divide-y divide-line-2 border-b border-line md:grid-cols-4 md:divide-y-0 {{ $mgr ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
    <div class="{{ $cell }}"><dt class="text-xs text-muted">Our price now</dt><dd class="num mt-0.5 text-lg font-medium">{{ aed($ours) }}</dd>@if($product->hasSale())<dd class="text-xs text-muted">on sale, regular {{ aed($product->woo_regular_price) }}</dd>@endif</div>
    <div class="{{ $cell }}"><dt class="text-xs text-muted">Suggested</dt><dd class="num mt-0.5 text-lg font-medium {{ $rec && $rec->recommended_price !== null && $ours !== null && (float)$rec->recommended_price !== (float)$ours ? 'text-ok' : '' }}">{{ aed($rec?->recommended_price) }}</dd>
      @php($d = $pct($rec?->recommended_price, $ours))@if($d !== null && abs($d) >= 0.05)<dd class="num text-xs text-muted">{{ $d > 0 ? '+' : '' }}{{ number_format($d, 1) }}% vs now</dd>@endif</div>
    <div class="{{ $cell }}"><dt class="text-xs text-muted">Market median</dt><dd class="num mt-0.5 text-lg font-medium">{{ aed($rec?->market_median) }}</dd><dd class="text-xs text-muted">lowest {{ aed($rec?->market_lowest) }} / {{ $rec?->eligible_count ?? 0 }} used</dd></div>
    @if($mgr)<div class="{{ $cell }}"><dt class="text-xs text-muted">Minimum safe price</dt><dd class="num mt-0.5 text-lg font-medium">{{ aed($rec?->minimum_price) }}</dd></div>@endif
    <div class="{{ $cell }}"><dt class="text-xs text-muted">{{ $mgr ? 'Profit at suggested' : 'Status' }}</dt>
      @if($mgr)<dd class="num mt-0.5 text-lg font-medium">{{ aed($rec?->expected_profit) }}</dd>@if($rec?->expected_margin !== null)<dd class="num text-xs text-muted">{{ rtrim(rtrim(number_format($rec->expected_margin*100,2),'0'),'.') }}% margin</dd>@endif
      @else<dd class="mt-1">@include('partials-status',['s'=>$rec->status ?? 'Not calculated'])</dd>@endif</div>
  </dl>

  {{-- Ladder + verdict --}}
  <section class="border-b border-line px-1 py-4 md:px-3" aria-label="Price position">
    @include('products._ladder')
  </section>
  @if($rec)
  <section class="border-b border-line px-4 py-4 md:px-5">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">@if($mgr)@include('partials-status',['s'=>$rec->status])@endif @foreach(($rec->tags ?? []) as $t)<span class="chip chip-info">{{ $t }}</span>@endforeach</div>
    <p class="mt-2 max-w-3xl text-sm">{{ $rec->explanation }}</p>
    @foreach(($rec->warnings ?? []) as $w)<p class="mt-1 text-sm text-warn">{{ $w }}</p>@endforeach
    <p class="mt-2 text-xs text-muted">Worked out {{ ago($rec->calculated_at) }} with the "{{ \App\Services\Pricing\PricingEngine::STRATEGIES[$rec->strategy] ?? $rec->strategy }}" strategy.</p>
  </section>
  @endif

  {{-- Decision --}}
  @if($canPublish)
  <section class="border-b border-line bg-wash px-4 py-4 md:px-5" aria-label="Decision"
    @if($calc) x-data='pricer(@json($calc))' @else x-data="{price:'{{ $rec->recommended_price }}'}" @endif>
    <form method="post" action="{{ route('publish',$product) }}">@csrf
      <input type="hidden" name="recommendation_id" value="{{ $rec->id }}">
      <div class="grid gap-4 md:grid-cols-[minmax(0,17rem)_1fr]">
        <div>
          <label class="lbl" for="price-{{ $product->id }}">Price to send to WooCommerce (AED)</label>
          <div class="flex">
            @if($calc)<button type="button" class="btn rounded-r-none" @click="nudge(-1)" aria-label="Lower the price by 1">@include('partials-icon',['n'=>'minus'])</button>@endif
            <input id="price-{{ $product->id }}" name="price" type="number" step="0.01" min="0.01" required x-model="price" value="{{ old('price', $rec->recommended_price) }}" class="inp num {{ $calc ? 'rounded-none text-center' : '' }} text-base font-medium">
            @if($calc)<button type="button" class="btn rounded-l-none" @click="nudge(1)" aria-label="Raise the price by 1">@include('partials-icon',['n'=>'plus'])</button>@endif
          </div>
          @if($calc)
          <div class="mt-2 flex flex-wrap gap-1.5">
            <button type="button" class="btn btn-sm" @click="set(cfg.suggested)">Suggested</button>
            <button type="button" class="btn btn-sm" @click="set(cfg.current)">Keep current</button>
            @if($calc['min'] !== null)<button type="button" class="btn btn-sm" @click="set(cfg.min)">Minimum safe</button>@endif
          </div>
          @endif
        </div>
        <div>
          @if($calc)
          <dl class="grid grid-cols-3 gap-3 text-sm" aria-live="polite">
            <div><dt class="text-xs text-muted">Profit per sale</dt><dd class="num text-base font-medium" :class="losing() ? 'text-bad' : ''" x-text="'AED ' + fmt(profit())"></dd></div>
            <div><dt class="text-xs text-muted">Margin</dt><dd class="num text-base font-medium" :class="losing() ? 'text-bad' : ''" x-text="(margin()*100).toFixed(1) + '%'"></dd></div>
            <div><dt class="text-xs text-muted">Change from now</dt><dd class="num text-base font-medium" x-text="pct(vsNow())"></dd></div>
          </dl>
          <p class="mt-2 text-sm font-medium text-bad" x-show="losing()" x-cloak>At this price every sale loses money.</p>
          <p class="mt-2 text-sm font-medium text-warn" x-show="belowMin() && !losing()" x-cloak>Below your minimum safe price. The system will block it unless an administrator overrides it.</p>
          @else
          <p class="text-sm text-muted">Add a supplier cost below to see the profit at each price.</p>
          @endif
          <div class="mt-3">
            <label class="lbl" for="note-{{ $product->id }}">Note (optional)</label>
            <input id="note-{{ $product->id }}" name="note" maxlength="500" class="inp">
          </div>
        </div>
      </div>
      @if(auth()->user()->isAdmin())
      <details class="mt-3 text-sm"><summary class="text-muted underline decoration-line underline-offset-2">Administrator override</summary>
        <div class="mt-2 flex flex-wrap items-center gap-2"><label class="flex items-center gap-2"><input type="checkbox" name="override" value="1">Publish even if a safety check fails</label><input name="reason" placeholder="Reason (required)" class="inp max-w-sm" aria-label="Override reason"></div></details>
      @endif
      <div class="mt-4 flex flex-wrap items-center gap-2">
        <button class="btn btn-solid" onclick="return confirm('Send this price to your live WooCommerce store?')">Approve and publish</button>
        <button class="btn" form="dismiss-{{ $product->id }}">Reject suggestion</button>
        <span class="text-xs text-muted">Nothing reaches the store until you press Approve.</span>
      </div>
    </form>
    <form id="dismiss-{{ $product->id }}" method="post" action="{{ route('dismiss',$product) }}">@csrf</form>
    @if(session('blocked_checks'))<ul class="mt-3 space-y-0.5 text-sm">@foreach(session('blocked_checks') as $c)<li class="flex gap-2"><span class="{{ $c['passed'] ? 'text-ok' : 'text-bad' }}">{{ $c['passed'] ? 'Pass' : 'Fail' }}</span><span>{{ $c['label'] }}@if(!$c['passed']) <span class="text-muted">{{ $c['message'] }}</span>@endif</span></li>@endforeach</ul>@endif
  </section>
  @endif

  {{-- Competitors --}}
  <section aria-labelledby="comp-h-{{ $product->id }}">
    <div class="flex items-center justify-between px-4 pt-4 pb-2 md:px-5"><h3 id="comp-h-{{ $product->id }}" class="text-sm">Competitor prices</h3><span class="text-xs text-muted">{{ $product->links->count() }} {{ \Illuminate\Support\Str::plural('link', $product->links->count()) }}</span></div>
    <ul class="divide-y divide-line-2 border-y border-line-2">
    @forelse($product->links as $l)
      @php($u = $usedMap->get($l->id))
      @php($dl = $pct($l->last_effective_price, $ours))
      @php($pts = $series[$l->id] ?? [])
      <li class="px-4 py-3 md:px-5 {{ $l->is_enabled ? '' : 'opacity-55' }}">
        <div class="grid gap-x-4 gap-y-2 md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_6rem_minmax(0,1.3fr)_auto] md:items-center">
          <div class="min-w-0">
            <p class="text-sm font-medium">{{ $l->competitor->name }}@if(! $l->is_enabled) <span class="chip ml-1">paused</span>@endif</p>
            <a href="{{ $l->url }}" target="_blank" rel="noopener" class="block truncate text-xs text-muted">{{ \Illuminate\Support\Str::limit($l->last_title ?: $l->url, 70) }}</a>
          </div>
          <div>
            <p class="num text-base font-medium">{{ aed($l->last_effective_price) }}</p>
            <p class="text-xs">
              @if($dl !== null && $l->last_effective_price !== null)<span class="{{ $dl < -0.05 ? 'text-bad' : ($dl > 0.05 ? 'text-ok' : 'text-muted') }}"><span class="num">{{ $dl > 0 ? '+' : '' }}{{ number_format($dl, 1) }}%</span> vs us</span>@endif
              @if($l->last_sale_price)<span class="text-muted"> / was {{ aed($l->last_regular_price) }}</span>@endif
              @if($l->last_source==='manual')<span class="text-muted"> / typed by hand</span>@endif
              @if($l->last_effective_price === null)<span class="text-muted">{{ $l->last_error ? 'could not read' : 'not checked yet' }}</span>@endif
            </p>
          </div>
          <div aria-hidden="true">
            @if(count($pts) >= 2)
              @php($mn = min($pts)) @php($mx = max($pts)) @php($rg = max($mx - $mn, 0.0001))
              @php($xy = collect($pts)->map(fn($v, $i) => round($i / (count($pts) - 1) * 88, 1).','.round(22 - ($v - $mn) / $rg * 20, 1))->implode(' '))
              <svg viewBox="0 0 88 24" class="h-6 w-22"><polyline points="{{ $xy }}" fill="none" stroke="currentColor" class="text-ink-2" stroke-width="1.5" stroke-linejoin="round"/></svg>
            @endif
          </div>
          <div class="text-xs">
            <p>{{ ['in_stock'=>'In stock','out_of_stock'=>'Out of stock','preorder'=>'Pre-order','unknown'=>'Stock unknown'][$l->last_availability] ?? '' }}
              <span class="chip {{ ['verified'=>'chip-ok','high_confidence'=>'chip-ok','needs_review'=>'chip-warn','mismatched'=>'chip-bad'][$l->match_status] ?? '' }} ml-1">{{ \App\Models\CompetitorLink::MATCH[$l->match_status] ?? $l->match_status }}</span></p>
            <p class="mt-0.5 text-muted">{!! $u ? ($u['used'] ? 'Used in the suggestion' : e('Not used: '.$u['reason'])) : '' !!}</p>
            <p class="mt-0.5 text-muted">Checked {{ ago($l->last_checked_at) }}@if($l->last_status && $l->last_status!=='ok') / <span class="text-bad">{{ str_replace('_',' ',$l->last_status) }}</span>@endif</p>
          </div>
          @if($mgr)
          <div class="relative justify-self-start md:justify-self-end" x-data="{o:false}" @keydown.escape.window="o=false">
            <button type="button" class="btn btn-sm" @click="o=!o" :aria-expanded="o">Actions @include('partials-icon',['n'=>'dots'])</button>
            <div class="menu right-0 mt-1 w-72" x-show="o" x-cloak @click.outside="o=false">
              <form method="post" action="{{ route('links.check',$l) }}">@csrf<button>Check this link now</button></form>
              @if($l->match_status!=='verified')<form method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="match_status" value="verified"><button>This is the right product</button></form>@endif
              @if($l->match_status!=='mismatched')<form method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="match_status" value="mismatched"><button class="text-bad!">This is the wrong product</button></form>@endif
              <form method="post" action="{{ route('links.update',$l) }}">@csrf<input type="hidden" name="is_enabled" value="{{ $l->is_enabled?0:1 }}"><button>{{ $l->is_enabled?'Pause this link':'Resume this link' }}</button></form>
              <form method="post" action="{{ route('links.manual',$l) }}" class="rule mt-1 grid grid-cols-2 gap-2 p-2">@csrf
                <p class="col-span-2 text-xs font-medium text-muted">Type a price by hand</p>
                <input name="regular" type="number" step="0.01" placeholder="Price" class="inp" required aria-label="Price">
                <input name="sale" type="number" step="0.01" placeholder="Sale price" class="inp" aria-label="Sale price">
                <select name="availability" class="inp" aria-label="Stock"><option value="in_stock">In stock</option><option value="out_of_stock">Out of stock</option></select>
                <button class="btn btn-sm">Save price</button>
              </form>
              <form method="post" action="{{ route('links.remove',$l) }}" onsubmit="return confirm('Remove this link?')" class="rule mt-1 pt-1">@csrf<button class="text-bad!">Remove link</button></form>
            </div>
          </div>
          @endif
        </div>
        @if($l->match_notes)<p class="mt-1 text-xs text-muted">{{ $l->match_notes }}</p>@endif
        @if($l->last_error)<p class="mt-1 text-xs text-muted">{{ $l->last_error }}</p>@endif
        @if($l->last_is_suspect && $mgr)<form method="post" action="{{ route('links.update',$l) }}" class="mt-1 flex flex-wrap items-center gap-2 text-xs text-warn">@csrf<input type="hidden" name="confirm_suspect" value="1">This price jumped a lot and is on hold until it repeats. <button class="btn btn-sm">The price is right, use it</button></form>@endif
      </li>
    @empty
      <li class="px-4 py-8 text-center text-sm text-muted md:px-5">No competitor links yet. Add one below or import your spreadsheet.</li>
    @endforelse
    </ul>
    @if($mgr)
    <details class="px-4 py-3 md:px-5" @if($errors->has('url')) open @endif>
      <summary class="inline-flex items-center gap-1.5 text-sm font-medium">@include('partials-icon',['n'=>'plus'])Add a competitor link</summary>
      <form method="post" action="{{ route('links.store',$product) }}" class="mt-3 grid max-w-3xl gap-3 md:grid-cols-[12rem_1fr_auto] md:items-end">@csrf
        <div><label class="lbl" for="lc-{{ $product->id }}">Competitor</label><select id="lc-{{ $product->id }}" name="competitor_id" class="inp">@foreach($competitors as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="lbl" for="lu-{{ $product->id }}">Product page address on their site</label><input id="lu-{{ $product->id }}" name="url" type="url" value="{{ old('url') }}" placeholder="https://..." class="inp" required>@error('url')<p class="err">{{ $message }}</p>@enderror</div>
        <button class="btn btn-solid">Add and check</button>
      </form>
    </details>
    @endif
  </section>

  {{-- Details tabs --}}
  <section class="border-t border-line" x-data="{t:'{{ $mgr ? 'cost' : 'history' }}'}">
    <div class="flex gap-5 overflow-x-auto border-b border-line px-4 md:px-5" role="tablist">
      @if($mgr)<button type="button" role="tab" class="tab" :class="t==='cost' ? 'tab-on' : ''" @click="t='cost'">Supplier cost</button>
      <button type="button" role="tab" class="tab" :class="t==='strategy' ? 'tab-on' : ''" @click="t='strategy'">Strategy</button>@endif
      <button type="button" role="tab" class="tab" :class="t==='history' ? 'tab-on' : ''" @click="t='history'">Price history</button>
      @if($logs->count())<button type="button" role="tab" class="tab" :class="t==='sent' ? 'tab-on' : ''" @click="t='sent'">Sent to store</button>@endif
    </div>

    @if($mgr)
    <div x-show="t==='cost'" class="px-4 py-4 md:px-5" role="tabpanel">
      @php($cc = $product->currentCost)
      @if($cc)<p class="text-sm">Latest cost <b class="num">{{ aed($cc->total()) }}</b> from {{ $cc->supplier_name }}
        <span class="text-muted">(item {{ aed($cc->purchase_price) }} + shipping {{ aed($cc->shipping_cost) }} + other {{ aed($cc->other_cost) }}), quoted {{ dt($cc->quoted_at,'d M Y') }}, {{ $cc->ageDays() }} days old</span>
        @if($cc->ageDays() > (int) app(\App\Services\Settings::class)->get('pricing.cost_max_age_days',7)) <span class="chip chip-warn ml-1">outdated</span>@endif</p>
      @else<p class="text-sm text-warn">No cost entered yet. A safe price cannot be worked out without it.</p>@endif
      <p class="mt-1 text-xs text-muted">Only managers and administrators can see costs.</p>
      <form method="post" action="{{ route('costs.store',$product) }}" class="mt-4 grid max-w-3xl gap-3 sm:grid-cols-2 lg:grid-cols-3">@csrf
        <div><label class="lbl" for="c-sup">Supplier</label><input id="c-sup" name="supplier_name" value="{{ old('supplier_name',$cc->supplier_name ?? '') }}" required class="inp"></div>
        <div><label class="lbl" for="c-pur">Purchase price (AED)</label><input id="c-pur" name="purchase_price" type="number" step="0.01" required class="inp num"></div>
        <div><label class="lbl" for="c-shp">Shipping (AED)</label><input id="c-shp" name="shipping_cost" type="number" step="0.01" value="0" class="inp num"></div>
        <div><label class="lbl" for="c-oth">Other costs (AED)</label><input id="c-oth" name="other_cost" type="number" step="0.01" value="0" class="inp num"></div>
        <div><label class="lbl" for="c-q">Quote date</label><input id="c-q" name="quoted_at" type="date" value="{{ now()->toDateString() }}" class="inp"></div>
        <div><label class="lbl" for="c-v">Valid until (optional)</label><input id="c-v" name="valid_until" type="date" class="inp"></div>
        <div class="sm:col-span-2 lg:col-span-3"><button class="btn btn-solid">Save new cost</button></div>
      </form>
      @if($product->costs->count()>1)
      <table class="table-x mt-5 max-w-xl"><thead><tr><th>Quote date</th><th>Supplier</th><th class="r">Total cost</th></tr></thead><tbody>@foreach($product->costs as $c)<tr><td>{{ dt($c->quoted_at,'d M Y') }}</td><td>{{ $c->supplier_name }}</td><td class="r num">{{ aed($c->total()) }}</td></tr>@endforeach</tbody></table>
      @endif
    </div>
    <div x-show="t==='strategy'" x-cloak class="px-4 py-4 md:px-5" role="tabpanel">
      <form method="post" action="{{ route('products.strategy',$product) }}" class="grid max-w-3xl gap-3 sm:grid-cols-2">@csrf
        <div><label class="lbl" for="s-st">Strategy for this product</label><select id="s-st" name="strategy" class="inp"><option value="">Use the default ({{ \App\Services\Pricing\PricingEngine::STRATEGIES[app(\App\Services\Settings::class)->string('pricing.strategy')] ?? '' }})</option>@foreach($strategies as $k=>$l)<option value="{{ $k }}" @selected($product->strategy===$k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="lbl" for="s-mp">Manual price (only for "Manual price")</label><input id="s-mp" name="manual_price" type="number" step="0.01" value="{{ $product->manual_price }}" class="inp num"></div>
        <div class="sm:col-span-2"><button class="btn btn-solid">Save strategy</button></div>
      </form>
    </div>
    @endif

    <div x-show="t==='history'" @if($mgr) x-cloak @endif class="overflow-x-auto" role="tabpanel">
      <table class="table-x"><thead><tr><th>When</th><th>Competitor</th><th class="r">Price</th><th>Change</th><th>Stock</th><th>Source</th></tr></thead><tbody>
      @forelse($history as $h)@php($lk=$product->links->firstWhere('id',$h->competitor_link_id))<tr><td class="num text-xs whitespace-nowrap">{{ dt($h->checked_at) }}</td><td>{{ $lk?->competitor->name }}</td><td class="r num">{{ aed($h->effective_price) }}</td><td class="text-xs">{{ str_replace('_',' ',$h->change_type) }}{{ $h->previous_effective_price && $h->change_type!=='first' ? ' (was '.\App\Support\Money::fmt($h->previous_effective_price,0).')' : '' }}</td><td class="text-xs">{{ str_replace('_',' ',$h->availability) }}</td><td class="text-xs">{{ $h->source }}</td></tr>
      @empty<tr><td colspan="6" class="py-6 text-center text-muted">Nothing recorded yet.</td></tr>@endforelse</tbody></table>
    </div>

    @if($logs->count())
    <div x-show="t==='sent'" x-cloak class="overflow-x-auto" role="tabpanel">
      <table class="table-x"><thead><tr><th>When</th><th class="r">Old to new</th><th>By</th><th>Result</th></tr></thead><tbody>@foreach($logs as $l)<tr><td class="num text-xs whitespace-nowrap">{{ dt($l->created_at) }}</td><td class="r num">{{ aed($l->old_price) }} to {{ aed($l->new_price) }}</td><td>{{ $l->user->name ?? '' }}</td><td><span class="chip {{ $l->status==='success'?'chip-ok':($l->status==='blocked'?'chip-warn':'chip-bad') }}">{{ $l->status }}</span></td></tr>@endforeach</tbody></table>
    </div>
    @endif
  </section>
</article>
