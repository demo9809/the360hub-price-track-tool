<?php

use Illuminate\Support\Facades\Schedule;

// Every minute: queue any competitor checks that are due.
Schedule::command('monitoring:dispatch-due')->everyMinute()->withoutOverlapping();
// Refresh the prices of tracked products from WooCommerce.
Schedule::command('woo:sync')->hourly()->withoutOverlapping();
// Re-evaluate recommendations so ageing costs and old prices are noticed.
Schedule::command('pricing:recalculate')->hourly()->withoutOverlapping();
Schedule::command('monitoring:prune')->dailyAt('03:30');
