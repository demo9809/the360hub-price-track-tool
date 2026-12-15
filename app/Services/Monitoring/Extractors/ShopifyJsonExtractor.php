<?php

namespace App\Services\Monitoring\Extractors;

use App\Services\Monitoring\ExtractionResult;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Reads Shopify's public product JSON (/products/<handle>.js). Prices there are in fils. */
class ShopifyJsonExtractor
{
    public static function jsonUrl(string $url): ?string
    {
        $p = parse_url($url);
        if (! $p || empty($p['host']) || ! preg_match('#/products/([^/?\#]+)#', $p['path'] ?? '', $m)) {
            return null;
        }
        $handle = preg_replace('/\.(js|json)$/', '', $m[1]);

        return ($p['scheme'] ?? 'https').'://'.$p['host'].'/products/'.$handle.'.js';
    }

    public static function variantFromUrl(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return isset($q['variant']) ? (string) $q['variant'] : null;
    }

    public function extract(string $json, ?string $variantId = null): ExtractionResult
    {
        $d = json_decode($json, true);
        if (! is_array($d) || ! isset($d['variants']) || ! is_array($d['variants']) || ! $d['variants']) {
            return ExtractionResult::failed('parse_failed', 'The product data was not in the expected Shopify format.');
        }
        $variant = null;
        if ($variantId !== null) {
            foreach ($d['variants'] as $v) {
                if ((string) ($v['id'] ?? '') === $variantId) {
                    $variant = $v;
                }
            }
            if (! $variant) {
                return ExtractionResult::failed('parse_failed', "Variant {$variantId} was not found on the product.");
            }
        } elseif (count($d['variants']) === 1) {
            $variant = $d['variants'][0];
        } else {
            return ExtractionResult::failed('parse_failed', 'This product has several variants. Add ?variant=ID to the link so the right one is tracked.');
        }

        $price = $this->fils($variant['price'] ?? null);
        if ($price === null) {
            return ExtractionResult::failed('parse_failed', 'The product has no readable price.');
        }
        $compare = $this->fils($variant['compare_at_price'] ?? null);
        if ($compare !== null && $compare->isGreaterThan($price)) {
            $regular = $compare;
            $sale = $price;
        } else {
            $regular = $price;
            $sale = null;
        }
        $title = $d['title'] ?? null;
        if (count($d['variants']) > 1 && ! empty($variant['title']) && $variant['title'] !== 'Default Title') {
            $title .= ' - '.$variant['title'];
        }

        return new ExtractionResult(
            'ok', null, $title ? mb_substr((string) $title, 0, 500) : null,
            ($variant['sku'] ?? '') !== '' ? (string) $variant['sku'] : null,
            ($variant['barcode'] ?? '') !== '' ? (string) $variant['barcode'] : null,
            $regular, $sale, $sale ?? $regular, 'AED',
            ! empty($variant['available']) ? 'in_stock' : 'out_of_stock',
        );
    }

    private function fils(mixed $v): ?BigDecimal
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        // Shopify's .js endpoint returns integer fils. A string with a dot is already decimal.
        $d = BigDecimal::of((string) $v);
        if (! str_contains((string) $v, '.')) {
            $d = $d->dividedBy(100, 2, RoundingMode::HalfUp);
        }

        return $d->isPositive() ? $d : null;
    }
}
