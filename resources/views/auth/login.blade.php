<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Log in | {{ config('app.name') }}</title><link rel="stylesheet" href="{{ asset('css/app.css') }}"></head>
<body><div class="login"><div class="card">
<h2 style="margin-top:0">The360Hub<br><small class="mute" style="font-weight:400">Price Intelligence</small></h2>
<form method="post" action="{{ route('login') }}" class="form" style="grid-template-columns:1fr">
@csrf
<div><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required autofocus>@error('email')<div class="err">{{ $message }}</div>@enderror</div>
<div><label>Password</label><input type="password" name="password" required></div>
<div class="row"><input type="checkbox" name="remember" id="rm"><label for="rm" style="margin:0">Keep me logged in</label></div>
<button class="btn primary">Log in</button>
</form></div></div></body></html>
