<!doctype html><html lang="en"><head>
@include('partials-head')
<title>Log in | {{ config('app.name') }}</title></head>
<body><div class="login-wrap"><div class="login"><div class="card">
<div class="brand" style="margin:0 0 22px"><i>360</i><div><b style="color:var(--ink)">The360Hub</b><small style="color:var(--mute)">Price Intelligence</small></div></div>
<form method="post" action="{{ route('login') }}" class="form" style="grid-template-columns:1fr">
@csrf
<div><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">@error('email')<div class="err">{{ $message }}</div>@enderror</div>
<div><label>Password</label><input type="password" name="password" required autocomplete="current-password"></div>
<div class="row"><input type="checkbox" name="remember" id="rm"><label for="rm" style="margin:0">Keep me logged in</label></div>
<button class="btn primary" style="justify-content:center">Log in</button>
</form></div></div></div></body></html>
