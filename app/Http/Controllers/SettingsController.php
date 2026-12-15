<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\Pricing\PricingEngine;
use App\Services\Settings;
use App\Services\Woo\WooClient;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /** Each group lists its keys and a validation rule. */
    private function groups(): array
    {
        return [
            'woo' => ['woo.url' => 'required|url|max:200', 'woo.consumer_key' => 'nullable|string|max:200', 'woo.consumer_secret' => 'nullable|string|max:200'],
            'pricing' => [
                'pricing.strategy' => 'required|in:'.implode(',', array_keys(PricingEngine::STRATEGIES)),
                'pricing.undercut_amount' => 'required|numeric|min:0', 'pricing.premium_percent' => 'required|numeric|min:0|max:100',
                'pricing.fixed_profit_amount' => 'required|numeric|min:0', 'pricing.target_margin' => 'required|numeric|min:0|max:0.9',
                'pricing.min_profit' => 'required|numeric|min:0', 'pricing.fee_rate' => 'required|numeric|min:0|max:0.5',
                'pricing.fee_fixed' => 'required|numeric|min:0', 'pricing.delivery_cost' => 'required|numeric|min:0',
                'pricing.prices_include_vat' => 'boolean', 'pricing.vat_rate' => 'required|numeric|min:0|max:0.5',
                'pricing.rounding_step' => 'required|numeric|min:0', 'pricing.tolerance_amount' => 'required|numeric|min:0',
                'pricing.min_competitors' => 'required|integer|min:1|max:10', 'pricing.cost_max_age_days' => 'required|integer|min:1|max:365',
                'pricing.use_regular_price' => 'boolean', 'pricing.accept_high_confidence' => 'boolean',
                'pricing.price_floor' => 'nullable|numeric|min:0', 'pricing.price_ceiling' => 'nullable|numeric|min:0',
            ],
            'monitoring' => [
                'monitoring.enabled' => 'boolean', 'monitoring.fresh_hours' => 'required|integer|min:1|max:720',
                'monitoring.request_timeout' => 'required|integer|min:5|max:60', 'monitoring.block_cooldown_hours' => 'required|integer|min:1|max:72',
                'monitoring.suspect_change_percent' => 'required|numeric|min:5|max:95',
            ],
            'publish' => [
                'publish.max_increase_percent' => 'required|numeric|min:0|max:100', 'publish.max_decrease_percent' => 'required|numeric|min:0|max:100',
                'publish.emergency_stop' => 'boolean',
            ],
            'alerts' => [
                'alerts.change_amount' => 'required|numeric|min:0', 'alerts.change_percent' => 'required|numeric|min:0',
                'alerts.email_to' => 'nullable|string|max:300', 'alerts.failure_threshold' => 'required|integer|min:1|max:100',
            ],
        ];
    }

    public function index(Settings $s)
    {
        $keys = collect($this->groups())->flatMap(fn ($g) => array_keys($g));
        $values = $keys->mapWithKeys(fn ($k) => [$k => in_array($k, config('priceintel.secret_keys')) ? '' : $s->get($k)])->all();

        return view('settings', [
            'v' => $values, 'strategies' => PricingEngine::STRATEGIES, 'wooKeysSet' => $s->isSet('woo.consumer_key') && $s->isSet('woo.consumer_secret'),
            'canEdit' => auth()->user()->isAdmin(),
        ]);
    }

    public function save(Request $r, Settings $s, string $group)
    {
        $rules = $this->groups()[$group] ?? abort(404);
        $input = [];
        foreach (array_keys($rules) as $k) {
            $input[str_replace('.', '_', $k)] = $r->input(str_replace('.', '_', $k));
        }
        $validated = validator($input, collect($rules)->mapWithKeys(fn ($v, $k) => [str_replace('.', '_', $k) => $v])->all())->validate();
        foreach ($rules as $k => $rule) {
            $field = str_replace('.', '_', $k);
            if (str_contains($rule, 'boolean')) {
                $s->set($k, $r->boolean($field));

                continue;
            }
            $val = $validated[$field] ?? null;
            if (in_array($k, config('priceintel.secret_keys'), true) && ($val === null || $val === '')) {
                continue; // blank means keep the saved secret
            }
            $s->set($k, $k === 'woo.url' ? rtrim((string) $val, '/') : $val);
        }
        ActivityLog::record('settings_saved', null, ['group' => $group]);
        if (in_array($group, ['pricing', 'publish'], true)) {
            \Illuminate\Support\Facades\Artisan::call('pricing:recalculate');
        }

        return back()->with('ok', 'Settings saved.');
    }

    public function testWoo(WooClient $woo)
    {
        $res = $woo->test();

        return back()->with($res['ok'] ? 'ok' : 'error', $res['message']);
    }
}
