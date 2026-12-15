<?php

namespace App\Console\Commands;

use App\Models\MonitoringLog;
use Illuminate\Console\Command;

class PruneLogs extends Command
{
    protected $signature = 'monitoring:prune {--days=90}';

    protected $description = 'Delete old monitoring logs (price history is never deleted)';

    public function handle(): int
    {
        $n = MonitoringLog::where('run_at', '<', now()->subDays((int) $this->option('days')))->delete();
        $this->info("Removed {$n} old log rows.");

        return self::SUCCESS;
    }
}
