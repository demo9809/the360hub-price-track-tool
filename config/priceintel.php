<?php

/*
 * Defaults for every business rule. Each key can be changed in the app under
 * Settings, which stores the new value in the database. Nothing here is a
 * hard rule: it is only the starting value.
 */
return [
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Dubai'),
    'user_agent' => env('MONITOR_USER_AGENT', 'The360HubPriceMonitor/1.0'),

    'defaults' => [
        // general
        'general.business_name' => 'The360Hub',

        // woocommerce (credentials are saved in the database, encrypted)
        'woo.url' => '',
        'woo.consumer_key' => '',
        'woo.consumer_secret' => '',

        // monitoring
        'monitoring.enabled' => true,
        'monitoring.request_timeout' => 20,
        'monitoring.retry_count' => 2,
        'monitoring.block_cooldown_hours' => 6,
        'monitoring.suspect_change_percent' => 40,
        'monitoring.fresh_hours' => 24,

        // pricing
        'pricing.strategy' => 'below_median',
        'pricing.undercut_amount' => '5.00',
        'pricing.premium_percent' => '3.0',
        'pricing.fixed_profit_amount' => '100.00',
        'pricing.target_margin' => '0.08',       // 8% of the selling price
        'pricing.min_profit' => '50.00',         // AED
        'pricing.fee_rate' => '0.025',           // payment fee, share of selling price
        'pricing.fee_fixed' => '0.00',           // payment fee, fixed AED per order
        'pricing.delivery_cost' => '0.00',       // AED per order
        'pricing.prices_include_vat' => true,
        'pricing.vat_rate' => '0.05',
        'pricing.rounding_step' => '1',          // AED, 0 means no rounding
        'pricing.tolerance_amount' => '10.00',   // AED, "close enough" band
        'pricing.min_competitors' => 2,
        'pricing.cost_max_age_days' => 7,
        'pricing.use_regular_price' => false,    // true ignores competitor promotions in the market price
        'pricing.accept_high_confidence' => true,// accept automatic "high confidence" matches
        'pricing.price_floor' => '',
        'pricing.price_ceiling' => '',

        // publishing safety
        'publish.max_increase_percent' => '15',
        'publish.max_decrease_percent' => '15',
        'publish.emergency_stop' => false,       // true blocks every price update

        // alerts
        'alerts.change_amount' => '50.00',
        'alerts.change_percent' => '2.0',
        'alerts.email_to' => '',
        'alerts.failure_threshold' => 5,
    ],

    'secret_keys' => ['woo.consumer_key', 'woo.consumer_secret'],
];
