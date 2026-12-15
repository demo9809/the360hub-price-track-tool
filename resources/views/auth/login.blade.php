<!doctype html><html lang="en"><head>
@include('partials-head')
<title>Log in | {{ config('app.name') }}</title></head>
<body class="min-h-dvh">
<div class="mx-auto grid min-h-dvh max-w-5xl items-center gap-10 px-5 py-10 md:grid-cols-[1fr_22rem]">
  <div class="hidden md:block">
    <p class="num text-5xl font-medium tracking-tight">360</p>
    <h1 class="mt-3 text-2xl">Price Desk</h1>
    <p class="mt-3 max-w-sm text-muted">See where every competitor sits against your price, and send a new price to the store only when you approve it.</p>
  </div>
  <main class="panel p-6">
    <p class="mb-5 flex items-baseline gap-2 md:hidden"><span class="num text-lg font-medium">360</span><span class="text-sm font-semibold">Price Desk</span></p>
    <h2 class="text-lg">Log in</h2>
    <form method="post" action="{{ route('login') }}" class="mt-4 grid gap-4">@csrf
      <div><label class="lbl" for="em">Email</label><input id="em" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="inp">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
      <div><label class="lbl" for="pw">Password</label><input id="pw" type="password" name="password" required autocomplete="current-password" class="inp"></div>
      <label class="flex min-h-11 items-center gap-2 text-sm md:min-h-0"><input type="checkbox" name="remember">Keep me logged in</label>
      <button class="btn btn-solid w-full">Log in</button>
    </form>
  </main>
</div>
</body></html>
