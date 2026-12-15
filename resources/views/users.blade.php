@extends('layouts.app')
@section('heading','Users')
@section('content')
<div class="hint"><b>Administrator</b> can do everything. <b>Pricing manager</b> can add products, enter costs, and publish prices. <b>Viewer</b> can look but not change anything and cannot see supplier costs.</div>
<div class="card" style="padding:0;overflow-x:auto"><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Active</th><th>Last login</th><th>New password</th><th></th></tr>
@foreach($users as $u)<tr>
<td>{{ $u->name }}</td><td>{{ $u->email }}</td>
<td><select name="role" form="uf{{ $u->id }}">@foreach($roles as $k=>$l)<option value="{{ $k }}" @selected($u->role===$k)>{{ $l }}</option>@endforeach</select></td>
<td><input type="checkbox" name="is_active" value="1" form="uf{{ $u->id }}" @checked($u->is_active)></td><td class="small">{{ ago($u->last_login_at) }}</td>
<td><input type="password" name="password" form="uf{{ $u->id }}" placeholder="leave empty to keep" autocomplete="new-password"></td><td><form id="uf{{ $u->id }}" method="post" action="{{ route('users.update',$u) }}">@csrf<button class="btn sm">Save</button></form></td></tr>@endforeach</table></div>
<div class="card"><h3>Add a user</h3><form method="post" action="{{ route('users.store') }}" class="form">@csrf
<div><label>Name</label><input name="name" required></div><div><label>Email</label><input name="email" type="email" required></div>
<div><label>Password (10+ characters)</label><input name="password" type="password" required autocomplete="new-password"></div>
<div><label>Role</label><select name="role" form="uf{{ $u->id }}">@foreach($roles as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
<div><button class="btn primary">Create user</button></div></form>@if($errors->any())<div class="err">{{ $errors->first() }}</div>@endif</div>
<div class="card"><h3>Change my password</h3><form method="post" action="{{ route('account.password') }}" class="form">@csrf
<div><label>Current password</label><input name="current_password" type="password" required></div>
<div><label>New password</label><input name="password" type="password" required autocomplete="new-password"></div>
<div><label>Repeat new password</label><input name="password_confirmation" type="password" required></div><div><button class="btn">Change</button></div></form></div>
@endsection
