<?php

namespace Database\Seeders;

use App\Models\Competitor;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Safe to run again: existing competitors are left as the administrator edited them. */
    public function run(): void
    {
        $rows = [
            ['Virgin Megastore', 'virgin-megastore', 'https://www.virginmegastore.ae', 'json_ld'],
            ['Ecity', 'ecity', 'https://ecityuae.ae', 'shopify_json'],
            ['Jumbo', 'jumbo', 'https://www.jumbo.ae', 'json_ld'],
        ];
        foreach ($rows as [$name, $slug, $url, $driver]) {
            Competitor::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'base_url' => $url, 'driver' => $driver, 'currency' => 'AED',
                'check_interval_minutes' => 360, 'min_request_interval_seconds' => 8,
            ]);
        }
    }
}
