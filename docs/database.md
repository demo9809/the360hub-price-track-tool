# Database Design

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 proposal, awaiting approval. This is a design document. No migration has been written.

## 1. Conventions

- Engine and charset: MySQL 8, InnoDB, `utf8mb4`.
- Keys: `BIGINT UNSIGNED` auto-increment `id` on every table, foreign keys enforced.
- Money: `DECIMAL(12,2)`. Rates and percentages: `DECIMAL(7,4)` stored as fractions (0.02 means 2 percent). Never floats.
- Time: all timestamps `TIMESTAMP`/`DATETIME` in UTC. The interface converts to Asia/Dubai.
- Soft deletes (`deleted_at`) on products, competitors, suppliers and links, so history never loses its parent.
- Immutable tables (no update or delete in application code): `competitor_price_history`, `supplier_cost_history`, `pricing_recommendations` (except a `superseded_at` marker), `price_sync_logs`, `activity_logs`. A database user for the app can be denied `UPDATE` and `DELETE` on the first one for extra safety.
- `store_id` is carried on Woo-related tables so more than one store can be added later. Launch uses one store.
- Enumerations are stored as strings and validated by PHP enums, not MySQL `ENUM`, so adding a value needs no migration.

## 2. Entity overview

```
users -< model_has_roles >- roles -< role_has_permissions >- permissions

woo_stores -< products -< product_variations
categories -< products
products -< competitor_product_links >- competitors
competitor_product_links -< competitor_price_history
competitor_product_links -< competitor_monitoring_logs
suppliers -< supplier_product_costs >- products / product_variations
products / variations -< pricing_rules
products / variations -< pricing_recommendations -< pricing_approvals -< price_sync_logs
alert_rules -< alerts -< notifications
woo_stores -< woo_sync_logs
system_settings, activity_logs, import_batches -< import_rows
```

`products` is the priceable item for simple products. For a variable product, the priceable unit is the variation. To avoid a nullable pair of columns in every price-related table, a `price_targets` table gives each priceable thing one id (see 2.1).

### 2.1 Why a `price_targets` table

Simple products and variations behave identically for costs, links, rules, recommendations and publishing. Rather than repeat a nullable pair everywhere, `price_targets` gives each priceable thing one id:

- a simple product has one target with `product_variation_id` NULL,
- a variable product has one target per variation, and the parent has none.

All price-related tables reference `price_target_id`. The WooCommerce publisher reads the target to decide whether to call the product or the variation endpoint.

## 3. Tables

Only business columns are listed. Every table also has `created_at` and `updated_at`, unless noted.

### 3.1 Access control

**users**: `name`, `email` (unique), `password`, `email_verified_at`, `is_active`, `last_login_at`, `two_factor_*` columns, `remember_token`.

**roles**, **permissions**, **model_has_roles**, **model_has_permissions**, **role_has_permissions**: the standard tables from the permissions package. Seeded roles: Super Administrator, Administrator, Pricing Manager, Analyst, Read-only Viewer. Permissions are granular strings such as `costs.view`, `costs.edit`, `prices.approve`, `prices.publish`, `settings.edit`, `competitors.manage`.

### 3.2 Catalog

**woo_stores**: `name`, `base_url`, `consumer_key` (encrypted), `consumer_secret` (encrypted), `read_only` (bool), `sync_frequency`, `last_synced_at`, `status`. Unique on `base_url`.

**categories**: `woo_store_id`, `woo_category_id` NULL, `parent_id` NULL, `name`, `slug`. Unique on (`woo_store_id`, `woo_category_id`).

**products**: `woo_store_id` NULL (NULL for manual products), `woo_product_id` NULL, `type` (`simple`, `variable`, `manual`), `name`, `sku`, `slug`, `permalink`, `category_id`, `brand`, `model_number`, `gtin`, `storage`, `ram`, `color`, `variant_label`, `region_version`, `woo_regular_price`, `woo_sale_price`, `woo_stock_status`, `woo_status` (`publish`, `draft`, `private`, `missing`), `is_monitored`, `monitor_frequency` NULL (override), `status`, `last_synced_at`, `original_name` (kept as imported), `original_category` (as in the Excel). Unique on (`woo_store_id`, `woo_product_id`). Index on `sku`, `gtin`, `brand`, `category_id`, `is_monitored`.

**product_variations**: `product_id`, `woo_variation_id`, `sku`, `attributes` (JSON), `storage`, `ram`, `color`, `gtin`, `woo_regular_price`, `woo_sale_price`, `woo_stock_status`, `last_synced_at`. Unique on (`product_id`, `woo_variation_id`).

**price_targets**: `product_id`, `product_variation_id` NULL, `is_monitored`, `monitor_frequency` NULL. Unique on (`product_id`, `product_variation_id`). A check that a variable parent has no target and a simple product has one is enforced in application code.

### 3.3 Competitors and links

**competitors**: `name` (unique), `slug` (unique), `base_url`, `logo_path`, `currency` (default AED), `driver` (`shopify_json`, `json_ld`, `html_selectors`, `manual`, `google_shopping`, `external_feed`), `driver_config` (JSON, for selectors or profile), `check_frequency`, `min_request_interval_seconds`, `user_agent` NULL, `respect_robots` (default true), `include_in_pricing`, `is_enabled`, `health_status`, `paused_until` NULL, `last_success_at`, `last_failure_at`, `consecutive_failures`.

**competitor_product_links**: `price_target_id`, `competitor_id`, `url` (original, as imported), `canonical_url` (normalised for duplicate detection), `is_enabled`, `check_frequency` NULL, `match_status` (`verified`, `high_confidence`, `needs_review`, `mismatched`), `match_score`, `match_notes`, `matched_by` NULL, `matched_at` NULL, `last_title`, `last_model_number`, `last_gtin`, `last_regular_price`, `last_sale_price`, `last_effective_price`, `last_currency`, `last_availability`, `last_source` (`auto`, `manual`, `aggregator`, `feed`), `last_checked_at`, `last_success_at`, `last_status`, `last_error`, `consecutive_failures`, `next_check_at`, `import_batch_id` NULL. Unique on (`competitor_id`, `canonical_url`) to catch duplicate links. Index on (`is_enabled`, `next_check_at`), (`price_target_id`), (`competitor_id`, `last_status`).

The `last_*` columns are a denormalised cache of the latest history row, kept so the dashboard does not scan history. The history table is the source of truth.

**competitor_price_history** (append-only): `competitor_product_link_id`, `checked_at`, `source` (`auto`, `manual`, `aggregator`, `feed`), `entered_by` NULL, `title`, `model_number`, `gtin`, `regular_price`, `sale_price`, `effective_price`, `currency`, `original_amount` NULL and `original_currency` NULL (for conversions), `availability`, `stock_text` NULL, `promotion_text` NULL, `change_type` (`first`, `increase`, `decrease`, `promo_started`, `promo_ended`, `unavailable`, `back_in_stock`, `unchanged`), `previous_effective_price` NULL, `is_suspect`, `raw_evidence` (JSON or text, trimmed), `http_status`, `duration_ms`. No `updated_at`. Index on (`competitor_product_link_id`, `checked_at`).

Only successful extractions are written here. A failed check never writes a price.

**competitor_monitoring_logs**: `competitor_product_link_id`, `competitor_id`, `run_at`, `outcome` (`ok`, `parse_failed`, `not_found`, `blocked`, `blocked_by_robots`, `timeout`, `http_error`, `validation_failed`), `http_status`, `duration_ms`, `message`, `attempt`. Kept for a limited period (for example 90 days) and pruned by a scheduled job. This is the only history table that is allowed to be pruned.

### 3.4 Suppliers and costs

**suppliers**: `name` (unique), `contact`, `notes`, `is_preferred_default`, `is_active`.

**supplier_product_costs**: `price_target_id`, `supplier_id`, `purchase_price`, `currency`, `shipping_cost`, `procurement_cost`, `payment_cost`, `other_cost`, `expected_availability`, `valid_from`, `valid_until` NULL, `quoted_at`, `is_preferred`, `is_current` (the latest quote per target and supplier), `notes`, `entered_by`. Index on (`price_target_id`, `is_current`). New quotes insert a new row and flip the older one's `is_current`. The previous quote is therefore always available, and "cheapest verified quote" is a query.

**supplier_cost_history**: an immutable copy written for every quote change, for the cost-trend chart: `supplier_product_cost_id`, `price_target_id`, `supplier_id`, `total_cost`, `currency`, `recorded_at`, `entered_by`. If `supplier_product_costs` rows are never updated except `is_current`, this table can be dropped and the cost rows act as history. Decision for review: keep one table.

### 3.5 Pricing

**pricing_rules**: `scope_type` (`global`, `category`, `brand`, `product`), `scope_id` NULL, `strategy`, `target_margin` NULL, `min_profit_amount` NULL, `fixed_profit_amount` NULL, `premium_percent` NULL, `undercut_amount` NULL, `payment_fee_rate`, `payment_fee_fixed`, `shipping_cost` NULL, `other_fixed_costs` NULL, `max_increase_percent`, `max_decrease_percent`, `price_floor` NULL, `price_ceiling` NULL, `rounding_mode`, `rounding_step`, `custom_formula` NULL, `priority`, `is_active`. The most specific active rule wins: product, then brand, then category, then global. Fields left NULL fall back to the next level, then to `system_settings`.

**pricing_recommendations** (immutable): `price_target_id`, `pricing_rule_id` NULL, `calculated_at`, `current_woo_price`, `supplier_cost_total`, `supplier_cost_id` NULL, `cost_age_hours`, `minimum_profitable_price`, `market_lowest`, `market_highest`, `market_median`, `market_average`, `verified_competitor_count`, `unavailable_count`, `excluded_count`, `strategy`, `recommended_price`, `expected_profit`, `expected_margin`, `expected_fee`, `market_position`, `percent_vs_median`, `status` (see the status list in the brief), `explanation` (text), `inputs` (JSON snapshot), `warnings` (JSON), `is_blocked` and `blocked_reason`, `superseded_at` NULL. Index on (`price_target_id`, `calculated_at`), (`status`).

**pricing_approvals**: `pricing_recommendation_id`, `price_target_id`, `status` (`pending`, `approved`, `rejected`, `edited`, `scheduled`, `published`, `failed`, `blocked`), `approved_price` (can differ from recommended), `override_reason` NULL, `override_authorised_by` NULL, `decided_by`, `decided_at`, `scheduled_for` NULL.

**price_sync_logs** (immutable): `pricing_approval_id`, `price_target_id`, `woo_store_id`, `old_price`, `new_price`, `old_regular_price`, `old_sale_price`, `field_written`, `user_id` NULL (NULL for scheduled automatic jobs, with `mode` = `auto`), `mode` (`manual`, `scheduled`, `auto`), `reason`, `calculation_inputs` (JSON), `safety_checks` (JSON, each check and its result), `request_payload` (JSON), `response_status`, `response_body` (JSON, trimmed), `status` (`success`, `failed`, `blocked`), `published_at`.

### 3.6 Alerts

**alert_rules**: `type` (competitor price drop, rise, median shift, supplier cost increase, unavailable, back in stock, uncompetitive, margin below target, cost outdated, repeated failure), `scope_type`, `scope_id` NULL, `threshold_amount` NULL, `threshold_percent` NULL, `channels` (JSON: in_app, email, whatsapp), `cooldown_minutes`, `recipients` (JSON), `is_active`.

**alerts**: `alert_rule_id`, `type`, `severity`, `price_target_id` NULL, `competitor_id` NULL, `link_id` NULL, `title`, `body`, `data` (JSON), `dedupe_key` (index), `first_seen_at`, `last_seen_at`, `occurrences`, `acknowledged_by` NULL, `acknowledged_at` NULL, `resolved_at` NULL. A repeated condition updates the open alert (`occurrences`) instead of creating a new one, which is the duplicate control.

**notifications**: Laravel's notifications table, used for in-app and email delivery records. Plus `delivery_status` on a dispatch log if WhatsApp is added.

### 3.7 Integration, import, settings and audit

**woo_sync_logs**: `woo_store_id`, `type` (`full`, `product`, `variations`, `test`), `started_at`, `finished_at`, `status`, `products_seen`, `created_count`, `updated_count`, `missing_count`, `error_count`, `message`, `error_detail` (JSON), `triggered_by` NULL.

**import_batches**: `type` (`excel_links`, `products_csv`), `original_filename`, `stored_path` (private storage, original kept), `file_hash`, `status` (`uploaded`, `previewed`, `committed`, `failed`), `row_count`, `success_count`, `failed_count`, `uploaded_by`, `committed_at`.

**import_rows**: `import_batch_id`, `row_number`, `raw` (JSON, the original row), `normalized` (JSON, after edits), `status` (`ok`, `warning`, `error`, `skipped`), `messages` (JSON), `product_id` NULL.

**system_settings**: `key` (unique), `group`, `value` (JSON), `type`, `updated_by`. Settings groups: general, monitoring, pricing, woocommerce, alerts, safety. Includes the global kill switch `publishing.auto_enabled` (default false) and `publishing.emergency_stop` (default false). Settings are read through one cached service.

**activity_logs** (immutable): `user_id` NULL, `event`, `subject_type`, `subject_id`, `properties` (JSON, old and new values with sensitive values masked), `ip_address`, `user_agent`, `created_at`.

Laravel's framework tables (`jobs`, `failed_jobs`, `job_batches`, `cache`, `sessions`, `password_reset_tokens`) are used as normal.

## 4. Key rules enforced at the database level

- A link is unique per competitor and normalised URL (`canonical_url`), so the same page cannot be attached twice.
- A price target is unique per product and variation.
- Foreign keys use `RESTRICT` for history tables and `CASCADE` only for pure child detail such as import rows.
- Money columns are `DECIMAL`, and price and cost columns carry `CHECK (value > 0)` where a zero would be invalid. A missing price is NULL, never 0.
- History tables have no `updated_at`, and the application database user can be denied `UPDATE` and `DELETE` on them.

## 5. Indexing and growth

Hot paths and their indexes:

| Query | Index |
|---|---|
| Find links due for checking | (`is_enabled`, `next_check_at`) on links |
| Latest price per link | cached `last_*` columns, or (`link_id`, `checked_at`) on history |
| Price chart for a product | (`link_id`, `checked_at`) on history |
| Products needing attention | (`status`) on recommendations and a product flag |
| Open alerts | (`dedupe_key`), (`resolved_at`) |

Growth estimate for history: rows per year equal links times checks per day times 365. At the default of a check every six hours, 2,000 links produce about 2.9 million rows a year, which MySQL handles easily. At a check every 15 minutes, 2,000 links would produce about 70 million rows a year. That is why the default frequency is hours, and why monthly partitioning of `competitor_price_history` is the planned answer if volume ever demands it. No partitioning at launch.

Writing a history row on every successful check (even when the price did not change) follows the brief. If volume becomes a problem, an alternative is to write a row only on change plus a periodic heartbeat, with `last_success_at` on the link proving freshness. This is a decision for review.

## 6. Open design questions

1. Keep `supplier_cost_history` or let `supplier_product_costs` rows serve as history (recommended: one table)?
2. Write a history row on every check, or on change plus heartbeat? Recommended default: every check, as the brief says.
3. Is a `price_targets` indirection acceptable? It removes a lot of nullable-pair logic, at the cost of one extra join.
