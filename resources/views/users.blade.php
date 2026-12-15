@extends('layouts.app')
@section('heading','Users')
@section('sub','Administrators can do everything. Pricing managers can add products, enter costs and publish prices. Viewers can look but not change anything, and cannot see supplier costs.')
@section('content')
<div class="panel overflow-x-auto"><table class="table-x"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Active</th><th>Last login</th><th>New password</th><th></th></tr></thead><tbody>
@foreach($users as $u)<tr>
<td class="font-medium">{{ $u->name }}</td><td class="text-xs">{{ $u->email }}</td>
<td><select name="role" form="uf{{ $u->id }}" class="inp w-44" aria-label="Role for {{ $u->name }}">@foreach($roles as $k=>$l)<option value="{{ $k }}" @selected($u->role===$k)>{{ $l }}</option>@endforeach</select></td>
<td><input type="checkbox" name="is_active" value="1" form="uf{{ $u->id }}" @checked($u->is_active) aria-label="Active"></td><td class="text-xs">{{ ago($u->last_login_at) }}</td>
<td><input type="password" name="password" form="uf{{ $u->id }}" placeholder="leave empty to keep" autocomplete="new-password" class="inp w-44" aria-label="New password for {{ $u->name }}"></td><td><form id="uf{{ $u->id }}" method="post" action="{{ route('users.update',$u) }}">@csrf<button class="btn btn-sm">Save</button></form></td></tr>@endforeach</tbody></table></div>

<div class="mt-6 grid items-start gap-5 lg:grid-cols-2">
<section class="panel"><div class="border-b border-line px-4 py-3"><h2 class="text-base">Add a user</h2></div>
<form method="post" action="{{ route('users.store') }}" class="grid gap-4 px-4 py-4 sm:grid-cols-2">@csrf
<div><label class="lbl" for="nu-n">Name</label><input id="nu-n" name="name" required class="inp"></div><div><label class="lbl" for="nu-e">Email</label><input id="nu-e" name="email" type="email" required class="inp"></div>
<div><label class="lbl" for="nu-p">Password (10+ characters)</label><input id="nu-p" name="password" type="password" required autocomplete="new-password" class="inp"></div>
<div><label class="lbl" for="nu-r">Role</label><select id="nu-r" name="role" class="inp">@foreach($roles as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
<div class="sm:col-span-2"><button class="btn btn-solid">Create user</button></div>@if($errors->any())<p class="err sm:col-span-2">{{ $errors->first() }}</p>@endif</form></section>
<section class="panel"><div class="border-b border-line px-4 py-3"><h2 class="text-base">Change my password</h2></div>
<form method="post" action="{{ route('account.password') }}" class="grid gap-4 px-4 py-4">@csrf
<div><label class="lbl" for="cp-c">Current password</label><input id="cp-c" name="current_password" type="password" required class="inp"></div>
<div><label class="lbl" for="cp-n">New password</label><input id="cp-n" name="password" type="password" required autocomplete="new-password" class="inp"></div>
<div><label class="lbl" for="cp-r">Repeat new password</label><input id="cp-r" name="password_confirmation" type="password" required class="inp"></div>
<div><button class="btn btn-solid">Change password</button></div></form></section>
</div>
@endsection
