<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->boolean('is_secret')->default(false);
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('source', 10)->default('woo'); // woo | manual
            $t->unsignedBigInteger('woo_product_id')->nullable();
            $t->unsignedBigInteger('woo_variation_id')->nullable();
            $t->string('woo_type', 20)->nullable();
            $t->string('name');
            $t->string('original_name')->nullable();
            $t->string('sku')->nullable()->index();
            $t->string('slug')->nullable();
            $t->string('permalink', 1000)->nullable();
            $t->string('category')->nullable()->index();
            $t->string('brand')->nullable();
            $t->decimal('woo_regular_price', 12, 2)->nullable();
            $t->decimal('woo_sale_price', 12, 2)->nullable();
            $t->string('woo_stock_status', 20)->nullable();
            $t->string('woo_status', 20)->nullable();
            $t->boolean('is_tracked')->default(true)->index();
            $t->string('strategy', 30)->nullable();
            $t->decimal('manual_price', 12, 2)->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('last_synced_at')->nullable();
            $t->timestamps();
            $t->unique(['woo_product_id', 'woo_variation_id']);
        });

        Schema::create('competitors', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('slug')->unique();
            $t->string('base_url');
            $t->string('driver', 30); // shopify_json | json_ld | manual
            $t->string('currency', 3)->default('AED');
            $t->unsignedInteger('check_interval_minutes')->default(360);
            $t->unsignedInteger('min_request_interval_seconds')->default(8);
            $t->boolean('is_enabled')->default(true);
            $t->boolean('include_in_pricing')->default(true);
            $t->string('health_status', 20)->default('healthy');
            $t->timestamp('paused_until')->nullable();
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('last_failure_at')->nullable();
            $t->timestamps();
        });

        Schema::create('competitor_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('competitor_id')->constrained()->restrictOnDelete();
            $t->string('url', 1000);
            $t->string('canonical_url', 700);
            $t->boolean('is_enabled')->default(true);
            $t->string('match_status', 20)->default('needs_review');
            $t->text('match_notes')->nullable();
            $t->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('check_interval_minutes')->nullable();
            $t->string('last_title', 500)->nullable();
            $t->string('last_sku')->nullable();
            $t->string('last_gtin')->nullable();
            $t->decimal('last_regular_price', 12, 2)->nullable();
            $t->decimal('last_sale_price', 12, 2)->nullable();
            $t->decimal('last_effective_price', 12, 2)->nullable();
            $t->string('last_availability', 20)->nullable();
            $t->string('last_source', 10)->nullable();
            $t->string('last_status', 30)->nullable();
            $t->text('last_error')->nullable();
            $t->boolean('last_is_suspect')->default(false);
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->timestamp('next_check_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['competitor_id', 'canonical_url']);
            $t->index(['product_id']);
        });

        Schema::create('price_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competitor_link_id')->constrained()->restrictOnDelete();
            $t->timestamp('checked_at');
            $t->string('source', 12)->default('auto');
            $t->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title', 500)->nullable();
            $t->string('sku')->nullable();
            $t->string('gtin')->nullable();
            $t->decimal('regular_price', 12, 2);
            $t->decimal('sale_price', 12, 2)->nullable();
            $t->decimal('effective_price', 12, 2);
            $t->string('currency', 3)->default('AED');
            $t->string('availability', 20)->default('unknown');
            $t->string('change_type', 20)->default('first');
            $t->decimal('previous_effective_price', 12, 2)->nullable();
            $t->boolean('is_suspect')->default(false);
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->index(['competitor_link_id', 'checked_at']);
        });

        Schema::create('monitoring_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competitor_link_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('competitor_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamp('run_at');
            $t->string('outcome', 30);
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->text('message')->nullable();
            $t->index(['competitor_id', 'run_at']);
        });

        Schema::create('supplier_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('supplier_name');
            $t->decimal('purchase_price', 12, 2);
            $t->decimal('shipping_cost', 12, 2)->default(0);
            $t->decimal('other_cost', 12, 2)->default(0);
            $t->text('notes')->nullable();
            $t->date('quoted_at');
            $t->date('valid_until')->nullable();
            $t->boolean('is_current')->default(true);
            $t->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['product_id', 'is_current']);
        });

        Schema::create('recommendations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->timestamp('calculated_at');
            $t->string('input_hash', 64)->index();
            $t->decimal('current_price', 12, 2)->nullable();
            $t->decimal('cost_total', 12, 2)->nullable();
            $t->unsignedInteger('cost_age_days')->nullable();
            $t->decimal('minimum_price', 12, 2)->nullable();
            $t->decimal('market_lowest', 12, 2)->nullable();
            $t->decimal('market_median', 12, 2)->nullable();
            $t->decimal('market_average', 12, 2)->nullable();
            $t->decimal('market_highest', 12, 2)->nullable();
            $t->unsignedSmallInteger('eligible_count')->default(0);
            $t->unsignedSmallInteger('excluded_count')->default(0);
            $t->string('strategy', 30);
            $t->decimal('recommended_price', 12, 2)->nullable();
            $t->decimal('expected_profit', 12, 2)->nullable();
            $t->decimal('expected_margin', 8, 4)->nullable();
            $t->decimal('expected_fee', 12, 2)->nullable();
            $t->string('status', 40)->index();
            $t->json('tags')->nullable();
            $t->json('warnings')->nullable();
            $t->text('explanation');
            $t->json('inputs')->nullable();
            $t->timestamp('superseded_at')->nullable();
            $t->index(['product_id', 'superseded_at']);
        });

        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recommendation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('status', 20)->default('pending'); // approved|rejected|published|failed|blocked
            $t->decimal('approved_price', 12, 2)->nullable();
            $t->boolean('override_used')->default(false);
            $t->text('override_reason')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('price_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('approval_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('old_price', 12, 2)->nullable();
            $t->decimal('new_price', 12, 2)->nullable();
            $t->string('field_written', 20)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('reason')->nullable();
            $t->json('safety_checks')->nullable();
            $t->json('request_payload')->nullable();
            $t->unsignedSmallInteger('response_status')->nullable();
            $t->text('response_body')->nullable();
            $t->string('status', 20); // success|failed|blocked
            $t->timestamp('created_at');
        });

        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 40)->index();
            $t->string('severity', 10)->default('info');
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('competitor_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('competitor_link_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('dedupe_key')->index();
            $t->unsignedInteger('occurrences')->default(1);
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->timestamp('read_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('emailed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('original_filename');
            $t->string('stored_path');
            $t->string('status', 20)->default('previewed'); // previewed|committed
            $t->json('rows')->nullable();
            $t->json('result')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('committed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event', 60)->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('properties')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['activity_logs', 'import_batches', 'alerts', 'price_sync_logs', 'approvals', 'recommendations', 'supplier_costs', 'monitoring_logs', 'price_history', 'competitor_links', 'competitors', 'products', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
