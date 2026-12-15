@php
$map=['Price Competitive'=>'chip-ok','Price Too High'=>'chip-warn','Price Too Low'=>'chip-info','Profit at Risk'=>'chip-bad','Supplier Cost Outdated'=>'chip-warn','Insufficient Market Data'=>'','Product Match Requires Review'=>'chip-warn','Market Below Minimum'=>'chip-info','Settings Need Attention'=>'chip-bad'];
@endphp
<span class="chip {{ $map[$s] ?? '' }}">{{ $s }}</span>
