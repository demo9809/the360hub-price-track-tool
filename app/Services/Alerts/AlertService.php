<?php

namespace App\Services\Alerts;

use App\Models\Alert;
use App\Services\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** In-app alerts with duplicate control. A repeat of an open alert only bumps its counter. */
class AlertService
{
    public function raise(string $type, string $severity, string $title, ?string $body, string $dedupeKey, array $refs = []): Alert
    {
        $open = Alert::where('dedupe_key', $dedupeKey)->whereNull('resolved_at')->first();
        if ($open) {
            $open->update(['occurrences' => $open->occurrences + 1, 'last_seen_at' => now(), 'body' => $body ?? $open->body]);

            return $open;
        }
        $alert = Alert::create([
            'type' => $type, 'severity' => $severity, 'title' => $title, 'body' => $body, 'dedupe_key' => $dedupeKey,
            'product_id' => $refs['product_id'] ?? null, 'competitor_id' => $refs['competitor_id'] ?? null,
            'competitor_link_id' => $refs['competitor_link_id'] ?? null,
            'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        $this->email($alert);

        return $alert;
    }

    public function resolve(string $dedupeKey): void
    {
        Alert::where('dedupe_key', $dedupeKey)->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }

    private function email(Alert $alert): void
    {
        $to = trim(app(Settings::class)->string('alerts.email_to'));
        if ($to === '' || config('mail.default') === 'log' && ! config('priceintel.email_in_log')) {
            return;
        }
        try {
            Mail::raw($alert->title."\n\n".($alert->body ?? ''), function ($m) use ($to, $alert) {
                $m->to(array_map('trim', explode(',', $to)))->subject('[Price Intelligence] '.$alert->title);
            });
            $alert->update(['emailed_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Alert email failed: '.$e->getMessage());
        }
    }
}
