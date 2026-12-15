{{-- Price ladder: where every competitor sits against our price, the minimum safe price and the suggestion. --}}
@php
$fmt0 = fn($v) => \App\Support\Money::fmt($v, 0);
$items = []; // [pos-value, name, number, kind, used]
$vals = [];
$ours = $product->wooPrice() !== null ? (float) $product->wooPrice() : null;
$sug = $rec && $rec->recommended_price !== null ? (float) $rec->recommended_price : null;
$min = ($mgr ?? false) && $rec && $rec->minimum_price !== null ? (float) $rec->minimum_price : null;
$comps = [];
foreach ($product->links as $l) {
  if (! $l->is_enabled || $l->last_effective_price === null) continue;
  $u = $usedMap->get($l->id);
  $comps[] = ['v' => (float) $l->last_effective_price, 'n' => $l->competitor->name, 'used' => (bool) ($u['used'] ?? false)];
}
foreach ($comps as $c) $vals[] = $c['v'];
foreach ([$ours, $sug, $min] as $v) if ($v !== null) $vals[] = $v;
$hasLadder = count($vals) >= 2;
if ($hasLadder) {
  $lo = min($vals); $hi = max($vals);
  $pad = max(($hi - $lo) * 0.1, $hi * 0.02);
  $lo -= $pad; $hi += $pad;
  $pos = fn($v) => round(($v - $lo) / ($hi - $lo) * 100, 2);
  // greedy label rows so labels never sit on top of each other
  $place = function(array $labels) use ($pos) {
    usort($labels, fn($a, $b) => $a['v'] <=> $b['v']);
    $rows = [];
    foreach ($labels as $i => $lab) {
      $p = $pos($lab['v']); $r = 0;
      while (isset($rows[$r]) && $p - $rows[$r] < 19) $r++;
      $rows[$r] = $p; $labels[$i]['p'] = $p; $labels[$i]['r'] = $r;
    }
    return [$labels, count($rows)];
  };
  $above = [];
  if ($ours !== null) $above[] = ['v' => $ours, 'name' => 'Now', 'k' => 'ours'];
  if ($sug !== null) $above[] = ['v' => $sug, 'name' => 'Suggested', 'k' => 'sug'];
  if ($min !== null) $above[] = ['v' => $min, 'name' => 'Minimum', 'k' => 'min'];
  [$above, $ra] = $place($above);
  $below = array_map(fn($c) => ['v' => $c['v'], 'name' => $c['n'], 'k' => $c['used'] ? 'comp' : 'comp-off'], $comps);
  [$below, $rb] = $place($below);
  $rowH = 34; $trackY = max($ra, 1) * $rowH + 8; $h = $trackY + 12 + max($rb, 1) * $rowH + 4;
}
@endphp
@if($hasLadder)
<div class="px-9 pt-2 pb-1" role="img" aria-label="Price ladder: competitor prices compared with our price, the minimum safe price and the suggested price">
  <div class="relative" style="height:{{ $h }}px">
    <div class="absolute inset-x-0 rounded-xs bg-line-2" style="top:{{ $trackY }}px;height:12px"></div>
    @if($min !== null)<div class="absolute left-0 rounded-l-xs" style="top:{{ $trackY }}px;height:12px;width:{{ $pos($min) }}%;background:repeating-linear-gradient(135deg,rgb(180 35 24/.22) 0 2px,transparent 2px 6px)" title="Below the minimum safe price a sale loses money"></div>@endif
    @foreach($above as $a)
      @php($top = $trackY - ($a['r'] + 1) * $rowH + 2)
      <div class="absolute w-px {{ $a['k']==='ours' ? 'bg-ink' : ($a['k']==='sug' ? 'bg-ok' : 'bg-bad') }}" style="left:{{ $a['p'] }}%;top:{{ $top + 28 }}px;height:{{ $trackY - $top - 28 + 12 }}px"></div>
    @endforeach
    @foreach($below as $b)
      <div class="absolute size-2.5 -translate-x-1/2 {{ $b['k']==='comp' ? 'bg-ink-2' : 'border border-faint bg-card' }}" style="left:{{ $b['p'] }}%;top:{{ $trackY + 1 }}px"></div>
      <div class="absolute w-px bg-faint/60" style="left:{{ $b['p'] }}%;top:{{ $trackY + 12 }}px;height:{{ $b['r'] * $rowH + 6 }}px"></div>
    @endforeach
    @foreach($above as $a)
      @php($top = $trackY - ($a['r'] + 1) * $rowH + 2)
      <div class="absolute -translate-x-1/2 bg-card px-1 text-center leading-tight whitespace-nowrap" style="left:{{ $a['p'] }}%;top:{{ $top }}px">
        <div class="text-[11px] {{ $a['k']==='sug' ? 'font-medium text-ok' : ($a['k']==='min' ? 'text-bad' : 'text-muted') }}">{{ $a['name'] }}</div>
        <div class="num text-xs font-medium">{{ $fmt0($a['v']) }}</div>
      </div>
    @endforeach
    @foreach($below as $b)
      @php($top = $trackY + 12 + $b['r'] * $rowH + 6)
      <div class="absolute -translate-x-1/2 bg-card px-1 text-center leading-tight whitespace-nowrap" style="left:{{ $b['p'] }}%;top:{{ $top }}px">
        <div class="max-w-24 truncate text-[11px] text-muted">{{ $b['name'] }}</div>
        <div class="num text-xs">{{ $fmt0($b['v']) }}</div>
      </div>
    @endforeach
    @if($ours !== null)<div class="absolute w-0.5 -translate-x-1/2 bg-ink" style="left:{{ $pos($ours) }}%;top:{{ $trackY - 6 }}px;height:24px"></div>@endif
    @if($sug !== null)<div class="absolute size-3 -translate-x-1/2 rotate-45 border-2 border-ok bg-card" style="left:{{ $pos($sug) }}%;top:{{ $trackY }}px"></div>@endif
  </div>
  <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-muted"><span><i class="mr-1 inline-block h-2.5 w-0.5 bg-ink align-middle"></i>our price now</span><span><i class="mr-1 inline-block size-2 rotate-45 border-2 border-ok align-middle"></i>suggested</span><span><i class="mr-1 inline-block size-2 bg-ink-2 align-middle"></i>competitor used</span><span><i class="mr-1 inline-block size-2 border border-faint align-middle"></i>not used</span>@if($min!==null)<span><i class="mr-1 inline-block h-2 w-3 align-middle" style="background:repeating-linear-gradient(135deg,rgb(180 35 24/.5) 0 2px,transparent 2px 4px)"></i>loses money</span>@endif</p>
</div>
@else
<p class="px-4 py-6 text-center text-sm text-muted">The price ladder appears once there are at least two prices to compare. Add competitor links and run a check.</p>
@endif
