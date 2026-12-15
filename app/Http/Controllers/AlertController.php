<?php

namespace App\Http\Controllers;

use App\Models\Alert;

class AlertController extends Controller
{
    public function index()
    {
        return view('alerts', ['alerts' => Alert::with('product')->orderByRaw('read_at is null desc')->orderByDesc('last_seen_at')->limit(200)->get()]);
    }

    public function read(Alert $alert)
    {
        $alert->update(['read_at' => now()]);

        return back();
    }

    public function readAll()
    {
        Alert::whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
