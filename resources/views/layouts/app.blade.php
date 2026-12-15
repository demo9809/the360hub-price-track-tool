<!doctype html>
<html lang="en">
<head>
@include('partials-head')
<title>@yield('title', 'Price Intelligence') | {{ config('app.name') }}</title>
</head>
<body>
@php($unread = \App\Models\Alert::whereNull('resolved_at')->whereNull('read_at')->count())
@php($nav = fn($r) => request()->routeIs($r) ? 'on' : '')
@php($me = auth()->user())
<div class="shell">
<nav class="side" id="side" aria-label="Main">
  <div class="brand"><i>360</i><div><b>The360Hub</b><small>Price Intelligence</small></div></div>
  <a class="{{ $nav('dashboard') }}" href="{{ route('dashboard') }}">@include('partials-icon',['n'=>'home'])Overview</a>
  <a class="{{ $nav('products.*') }}" href="{{ route('products.index') }}">@include('partials-icon',['n'=>'box'])Products</a>
  <a class="{{ $nav('recommendations') }}" href="{{ route('recommendations') }}">@include('partials-icon',['n'=>'trend'])Recommendations</a>
  <a class="{{ $nav('price-updates') }}" href="{{ route('price-updates') }}">@include('partials-icon',['n'=>'history'])Price updates</a>
  <a class="{{ $nav('alerts') }}" href="{{ route('alerts') }}">@include('partials-icon',['n'=>'bell'])Alerts @if($unread)<span class="badge">{{ $unread }}</span>@endif</a>
  <div class="sep">Setup</div>
  <a class="{{ $nav('competitors') }}" href="{{ route('competitors') }}">@include('partials-icon',['n'=>'store'])Competitors</a>
  @if($me->canManage())<a class="{{ $nav('import*') }}" href="{{ route('import') }}">@include('partials-icon',['n'=>'upload'])Import links</a>@endif
  <a class="{{ $nav('settings') }}" href="{{ route('settings') }}">@include('partials-icon',['n'=>'sliders'])Settings</a>
  @if($me->isAdmin())
  <a class="{{ $nav('users') }}" href="{{ route('users') }}">@include('partials-icon',['n'=>'users'])Users</a>
  <a class="{{ $nav('activity') }}" href="{{ route('activity') }}">@include('partials-icon',['n'=>'list'])Activity log</a>
  @endif
  <div class="sep">Reports</div>
  <a href="{{ route('export.comparison', 'xlsx') }}">@include('partials-icon',['n'=>'download'])Download Excel</a>
  <a href="{{ route('export.comparison', 'csv') }}">@include('partials-icon',['n'=>'download'])Download CSV</a>
  <div class="foot">Prices are only sent to WooCommerce after a person approves them.</div>
</nav>
<div class="scrim" id="scrim"></div>
<main class="main">
  <div class="top">
    <button class="menu-btn" id="menuBtn" aria-label="Open menu" aria-controls="side">@include('partials-icon',['n'=>'menu'])</button>
    <h2>@yield('heading')</h2>
    @if($me->canManage())<button type="button" class="btn primary checkbtn" data-check-all title="Check every competitor link now">@include('partials-icon',['n'=>'refresh'])<span>Check prices now</span></button>@endif
    <details class="who"><summary><span class="avatar">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span><span class="nm">{{ $me->name }}</span></summary>
      <div class="menu"><p><b>{{ $me->name }}</b><br><span class="mute small">{{ \App\Models\User::ROLES[$me->role] ?? $me->role }}<br>{{ $me->email }}</span></p>
      <form method="post" action="{{ route('logout') }}">@csrf <button class="btn">Log out</button></form></div></details>
  </div>
  @if(session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
  @if(session('error'))<div class="flash error">{{ session('error') }}</div>@endif
  @if(session('import_messages'))<div class="card"><h3>Import notes</h3><ul>@foreach(session('import_messages') as $m)<li class="small">{{ $m }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
</div>

@if($me->canManage())
<dialog id="checkNow"><div class="in">
  <h3>Checking competitor prices</h3>
  <p class="mute small" id="cnText" style="margin:0">Starting...</p>
  <div class="prog spin" id="cnProg"><i id="cnBar"></i></div>
  <p id="cnCount" style="margin:0 0 16px;font-weight:600"></p>
  <p class="small mute" style="margin:0 0 16px">One page per competitor at a time, with a pause between requests, so the sites are not overloaded. You can keep this window open or close it; closing stops the run.</p>
  <div class="row" style="justify-content:flex-end"><button class="btn" id="cnStop" type="button">Stop</button><button class="btn primary" id="cnDone" type="button" hidden>Show the new prices</button></div>
</div></dialog>
@endif

<script>
(function(){
  var b=document.body,menu=document.getElementById('menuBtn'),scrim=document.getElementById('scrim');
  function t(o){b.classList.toggle('nav-open',o)}
  if(menu){menu.addEventListener('click',function(){t(!b.classList.contains('nav-open'))});scrim.addEventListener('click',function(){t(false)});}
  document.addEventListener('keydown',function(e){if(e.key==='Escape')t(false)});
  var dlg=document.getElementById('checkNow'); if(!dlg) return;
  var txt=document.getElementById('cnText'),bar=document.getElementById('cnBar'),prog=document.getElementById('cnProg'),cnt=document.getElementById('cnCount'),stop=document.getElementById('cnStop'),done=document.getElementById('cnDone');
  var token=document.querySelector('meta[name=csrf-token]').content,stopped=false,did=0,url={!! json_encode(route('check.batch')) !!};
  function sleep(ms){return new Promise(function(r){setTimeout(r,ms)})}
  async function run(){
    stopped=false;did=0;var st={};stop.hidden=false;done.hidden=true;prog.classList.add('spin');bar.style.width='';cnt.textContent='';txt.textContent='Starting...';
    if(!dlg.open)dlg.showModal();
    var ok=0,bad=0;
    while(!stopped){
      var t0=Date.now(),r;
      try{
        var res=await fetch(url,{method:'POST',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(st)});
        if(res.status===419){txt.textContent='This page was open too long. Reload it and try again.';break}
        if(res.status===403){txt.textContent='Your role is not allowed to run checks.';break}
        if(!res.ok){txt.textContent='The server had a problem (code '+res.status+'). Try again in a minute.';break}
        r=await res.json();
      }catch(e){txt.textContent='Could not reach the server. Check your connection and try again.';break}
      st={since:r.since,total:r.total};ok+=r.ok;bad+=r.failed;
      if(r.total===0){txt.textContent='Nothing to check yet. Add competitor links to your products first.';prog.classList.remove('spin');break}
      var n=r.total-r.remaining;prog.classList.remove('spin');bar.style.width=Math.round(n/r.total*100)+'%';
      cnt.textContent=n+' of '+r.total+' links checked'+(bad?' ('+bad+' could not be read)':'');did=n;
      txt.textContent=r.finished?'Finished.':'Working through your competitor links...';
      if(r.finished){break}
      await sleep(Math.max(500,r.wait*1000-(Date.now()-t0)));
    }
    prog.classList.remove('spin');stop.hidden=true;done.hidden=false;if(stopped)txt.textContent='Stopped. Prices already checked are saved.';
  }
  stop.addEventListener('click',function(){stopped=true});
  done.addEventListener('click',function(){dlg.close();location.reload()});
  dlg.addEventListener('close',function(){stopped=true;if(did>0)location.reload()});
  document.querySelectorAll('[data-check-all]').forEach(function(x){x.addEventListener('click',run)});
})();
</script>
</body>
</html>
