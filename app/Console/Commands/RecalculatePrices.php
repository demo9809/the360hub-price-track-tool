<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Pricing\RecommendationService;
use Illuminate\Console\Command;

class RecalculatePrices extends Command
{
    protected $signature = 'pricing:recalculate';

    protected $description = 'Recalculate recommendations for every tracked product';

    public function handle(RecommendationService $recs): int
    {
        $n = 0;
        foreach (Product::where('is_tracked', true)->cursor() as $p) {
            $recs->recalculate($p);
            $n++;
        }
        $this->info("Recalculated {$n} products.");

        return self::SUCCESS;
    }
}
