<?php

namespace App\Services\Publishing;

use App\Models\Approval;
use App\Models\PriceSyncLog;
use App\Models\Product;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\RecommendationService;
use App\Services\Settings;
use App\Services\Woo\WooClient;
use App\Services\Woo\WooException;
use App\Support\Money;

/** Checks every safety rule, then writes one price to WooCommerce and records everything. */
class Publisher
{
    public function __construct(
        private WooClient $woo, private Settings $s, private PricingEngine $engine, private RecommendationService $recs,
    ) {}

    /**
     * @return array<int,array{key:string,label:string,passed:bool,message:string,overridable:bool}>
     */
    public function checks(Product $p, string $newPrice, ?Recommendation $basis, ?string $livePrice, bool $liveFetched): array
    {
        $out = [];
        $add = function (string $key, string $label, bool $ok, string $msg, bool $overridable = true) use (&$out) {
            $out[] = ['key' => $key, 'label' => $label, 'passed' => $ok, 'message' => $ok ? 'OK' : $msg, 'overridable' => $overridable];
        };
        $price = Money::dOrNull($newPrice);
        $add('stop', 'Emergency stop is off', ! $this->s->bool('publish.emergency_stop'), 'The emergency stop is on. All price updates are blocked.', false);
        $add('woo', 'WooCommerce is connected', $this->woo->configured() && $p->source === 'woo' && $p->woo_product_id, 'This product is not linked to a connected WooCommerce store.', false);
        $add('valid', 'Price is a valid amount', $price !== null && $price->isPositive(), 'The price must be a positive amount.', false);
        $add('fresh_live', 'Live WooCommerce price was read', $liveFetched, 'The current price could not be read from WooCommerce, so the change is not safe to make.', false);

        ['input' => $in] = $this->recs->build($p);
        $costOk = $in->costTotal !== null && ($in->costAgeDays === null || $in->costAgeDays <= $in->costMaxAgeDays);
        $add('cost', 'Supplier cost is fresh', $costOk, 'There is no supplier cost, or it is older than the allowed '.$in->costMaxAgeDays.' days.');
        if ($costOk && $price) {
            try {
                $min = $this->engine->minimumPrice($in);
                $add('min', 'Price is at or above the minimum profitable price', $price->isGreaterThanOrEqualTo($min), 'AED '.Money::fmt($price).' is below the minimum profitable price of AED '.Money::fmt($min).'.');
            } catch (\InvalidArgumentException $e) {
                $add('min', 'Pricing settings are valid', false, $e->getMessage(), false);
            }
        } else {
            $add('min', 'Price is at or above the minimum profitable price', false, 'The minimum price cannot be checked without a fresh supplier cost.');
        }
        if ($price) {
            $floor = Money::dOrNull($this->s->string('pricing.price_floor'));
            $ceil = Money::dOrNull($this->s->string('pricing.price_ceiling'));
            $add('bounds', 'Price is inside the floor and ceiling', ! ($floor && $price->isLessThan($floor)) && ! ($ceil && $price->isGreaterThan($ceil)), 'The price is outside the configured floor or ceiling.');
        }
        if ($price && $livePrice !== null && (float) $livePrice > 0) {
            $pct = ((float) (string) $price - (float) $livePrice) / (float) $livePrice * 100;
            $maxUp = (float) $this->s->get('publish.max_increase_percent', 15);
            $maxDown = (float) $this->s->get('publish.max_decrease_percent', 15);
            $ok = $pct <= $maxUp + 1e-9 && $pct >= -$maxDown - 1e-9;
            $add('change', 'Change is within the allowed size', $ok, sprintf('The change is %+.1f%%. The limit is +%s%% up and -%s%% down.', $pct, $maxUp, $maxDown));
        }
        if (in_array($in->strategy, PricingEngine::MARKET_STRATEGIES, true)) {
            $add('market', 'Enough verified, fresh competitor prices', count($in->marketPrices) >= max(1, $in->minCompetitors), 'Only '.count($in->marketPrices).' usable competitor prices. At least '.$in->minCompetitors.' are needed.');
        }
        if ($basis && $livePrice !== null && $basis->current_price !== null) {
            $same = abs((float) $basis->current_price - (float) $livePrice) < 0.005;
            $add('drift', 'WooCommerce price has not changed since this recommendation', $same, 'The price in WooCommerce is now AED '.Money::fmt($livePrice).', not AED '.Money::fmt($basis->current_price).'. Refresh and review before publishing.', false);
        }

        return $out;
    }

    public function publish(Product $p, string $newPrice, User $user, ?Recommendation $basis = null, bool $override = false, ?string $reason = null, ?string $note = null): PriceSyncLog
    {
        $newPrice = number_format((float) $newPrice, 2, '.', '');
        $approval = Approval::create([
            'recommendation_id' => $basis?->id, 'product_id' => $p->id, 'status' => 'approved', 'approved_price' => $newPrice,
            'override_used' => false, 'note' => $note, 'decided_by' => $user->id, 'decided_at' => now(),
        ]);

        $live = null;
        $liveFetched = false;
        $liveSale = false;
        try {
            if ($this->woo->configured() && $p->source === 'woo') {
                $w = $this->woo->fetchFor($p);
                if ($w) {
                    $liveSale = $w['sale'] !== null && (float) $w['sale'] > 0;
                    $live = $liveSale ? $w['sale'] : $w['regular'];
                    $liveFetched = true;
                }
            }
        } catch (WooException) {
        }

        $checks = $this->checks($p, $newPrice, $basis, $live, $liveFetched);
        $failed = array_filter($checks, fn ($c) => ! $c['passed']);
        $blockedHard = array_filter($failed, fn ($c) => ! $c['overridable']);
        $canOverride = $override && $user->isAdmin() && trim((string) $reason) !== '';
        $field = $liveSale ? 'sale_price' : 'regular_price';
        $base = [
            'approval_id' => $approval->id, 'product_id' => $p->id, 'old_price' => $live, 'new_price' => $newPrice, 'field_written' => $field,
            'user_id' => $user->id, 'reason' => $reason ?: $note, 'safety_checks' => $checks, 'created_at' => now(),
        ];

        if ($blockedHard || ($failed && ! $canOverride)) {
            $approval->update(['status' => 'blocked']);

            return PriceSyncLog::create($base + ['status' => 'blocked', 'response_body' => 'Blocked: '.implode(' ', array_map(fn ($c) => $c['label'].' ('.$c['message'].')', $failed))]);
        }
        if ($failed) {
            $approval->update(['override_used' => true, 'override_reason' => $reason]);
        }

        try {
            [$status, $body] = $this->woo->updatePrice($p, $newPrice, $field);
        } catch (WooException $e) {
            $approval->update(['status' => 'failed']);

            return PriceSyncLog::create($base + ['status' => 'failed', 'request_payload' => [$field => $newPrice], 'response_body' => $e->getMessage()]);
        }

        $approval->update(['status' => 'published']);
        $p->update($field === 'sale_price' ? ['woo_sale_price' => $newPrice] : ['woo_regular_price' => $newPrice]);
        $log = PriceSyncLog::create($base + [
            'status' => 'success', 'request_payload' => [$field => $newPrice], 'response_status' => $status,
            'response_body' => mb_substr(json_encode(['id' => $body['id'] ?? null, 'price' => $body['price'] ?? null, 'regular_price' => $body['regular_price'] ?? null, 'sale_price' => $body['sale_price'] ?? null]), 0, 2000),
        ]);
        $this->recs->recalculate($p->fresh());

        return $log;
    }
}
