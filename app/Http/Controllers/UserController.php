<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('users', ['users' => User::orderBy('name')->get(), 'roles' => User::ROLES]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:10', 'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        $u = User::create($d + ['is_active' => true]);
        ActivityLog::record('user_created', $u);

        return back()->with('ok', 'User created. Tell them their password in person; they can change it after logging in.');
    }

    public function update(Request $r, User $user)
    {
        $d = $r->validate(['role' => ['required', Rule::in(array_keys(User::ROLES))], 'password' => 'nullable|string|min:10']);
        $active = $r->boolean('is_active');
        if ($user->id === $r->user()->id && (! $active || $d['role'] !== 'admin')) {
            return back()->with('error', 'You cannot remove your own administrator access.');
        }
        $upd = ['role' => $d['role'], 'is_active' => $active];
        if (! empty($d['password'])) {
            $upd['password'] = $d['password'];
        }
        $user->update($upd);
        ActivityLog::record('user_updated', $user, ['role' => $d['role'], 'active' => $active]);

        return back()->with('ok', 'User saved.');
    }

    public function activity()
    {
        return view('activity', ['logs' => \App\Models\ActivityLog::with('user')->latest('id')->paginate(60)]);
    }
}
