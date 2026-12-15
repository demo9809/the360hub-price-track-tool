@php
$map=['Price Competitive'=>'ok','Price Too High'=>'warn','Price Too Low'=>'info','Profit at Risk'=>'bad','Supplier Cost Outdated'=>'warn','Insufficient Market Data'=>'','Product Match Requires Review'=>'warn','Market Below Minimum'=>'info','Settings Need Attention'=>'bad'];
@endphp
<span class="pill {{ $map[$s] ?? '' }}">{{ $s }}</span>
