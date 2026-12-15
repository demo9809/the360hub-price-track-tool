<?php

use Illuminate\Support\Facades\Schedule;

// Every minute: queue any competitor checks that are due.
Schedule::command('monitoring:dispatch-due')->everyMinute()->withoutOverlapping();
// Refresh the prices of tracked products from WooCommerce.
Schedule::command('woo:sync')->hourly()->withoutOverlapping();
// Re-evaluate recommendations so ageing costs and old prices are noticed.
Schedule::command('pricing:recalculate')->hourly()->withoutOverlapping();
Schedule::command('monitoring:prune')->dailyAt('03:30');

// Shared hosting has no always-on worker. When QUEUE_VIA_SCHEDULER=true the cron job that runs the
// scheduler also works through waiting checks for up to 50 seconds each minute.
if (env('QUEUE_VIA_SCHEDULER', false)) {
    // After uploading a newer version, its database changes are applied within a few minutes.
    Schedule::command('migrate --force')->everyFiveMinutes()->withoutOverlapping();
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=1 --timeout=45')->everyMinute()->withoutOverlapping();
}
