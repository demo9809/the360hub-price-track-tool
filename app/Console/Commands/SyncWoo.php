<?php

namespace App\Console\Commands;

use App\Services\Woo\ProductTracker;
use App\Services\Woo\WooClient;
use Illuminate\Console\Command;

class SyncWoo extends Command
{
    protected $signature = 'woo:sync';

    protected $description = 'Refresh WooCommerce prices of the products you track (not the whole catalogue)';

    public function handle(WooClient $woo, ProductTracker $tracker): int
    {
        if (! $woo->configured()) {
            $this->line('WooCommerce is not connected. Skipping.');

            return self::SUCCESS;
        }
        [$updated, $failed, $messages] = $tracker->syncTracked();
        $this->info("Updated {$updated}, failed {$failed}.");
        foreach ($messages as $m) {
            $this->warn($m);
        }

        return self::SUCCESS;
    }
}
