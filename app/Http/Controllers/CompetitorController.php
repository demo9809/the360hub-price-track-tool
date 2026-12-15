<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competitor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompetitorController extends Controller
{
    public function index()
    {
        return view('competitors', ['competitors' => Competitor::withCount(['links' => fn ($q) => $q->where('is_enabled', true)])->orderBy('name')->get(), 'drivers' => Competitor::DRIVERS]);
    }

    private function rules(?Competitor $c = null): array
    {
        return [
            'name' => 'required|string|max:80|unique:competitors,name'.($c ? ','.$c->id : ''),
            'base_url' => 'required|url|max:200', 'driver' => 'required|in:'.implode(',', array_keys(Competitor::DRIVERS)),
            'check_interval_minutes' => 'required|integer|min:15|max:10080', 'min_request_interval_seconds' => 'required|integer|min:2|max:600',
            'currency' => 'required|string|size:3',
        ];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules());
        $c = Competitor::create($d + ['slug' => Str::slug($d['name']).'-'.Str::lower(Str::random(3)), 'is_enabled' => true, 'include_in_pricing' => true]);
        ActivityLog::record('competitor_added', $c);

        return back()->with('ok', 'Competitor added.');
    }

    public function update(Request $r, Competitor $competitor)
    {
        $d = $r->validate($this->rules($competitor));
        $competitor->update($d + ['is_enabled' => $r->boolean('is_enabled'), 'include_in_pricing' => $r->boolean('include_in_pricing')]);
        if ($r->boolean('resume')) {
            $competitor->update(['paused_until' => null, 'health_status' => 'healthy', 'consecutive_failures' => 0]);
        }
        ActivityLog::record('competitor_updated', $competitor);

        return back()->with('ok', 'Competitor saved.');
    }
}
