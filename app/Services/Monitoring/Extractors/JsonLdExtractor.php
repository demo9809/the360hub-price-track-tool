<?php

namespace App\Services\Monitoring\Extractors;

use App\Services\Monitoring\ExtractionResult;
use App\Support\Money;
use Brick\Math\BigDecimal;

/** Reads schema.org Product data from a page. Never guesses a price. */
class JsonLdExtractor
{
    public function extract(string $html): ExtractionResult
    {
        $product = $this->findProduct($this->blocks($html));
        if (! $product) {
            return ExtractionResult::failed('parse_failed', 'No product data (JSON-LD) was found on the page.');
        }
        $offer = $this->firstOffer($product['offers'] ?? null);
        if (! $offer) {
            return ExtractionResult::failed('parse_failed', 'The page has product data but no offer.');
        }
        [$regular, $sale] = $this->prices($offer);
        if ($regular === null && $sale === null) {
            return ExtractionResult::failed('parse_failed', 'The offer has no readable price.');
        }
        $effective = $sale ?? $regular;
        $regular ??= $effective;
        $currency = $offer['priceCurrency'] ?? ($offer['priceSpecification']['priceCurrency'] ?? null) ?? 'AED';
        if (is_array($currency)) {
            $currency = 'AED';
        }

        return new ExtractionResult(
            'ok', null,
            $this->str($product['name'] ?? null),
            $this->str($product['sku'] ?? ($offer['sku'] ?? null)),
            $this->str($product['gtin13'] ?? $product['gtin'] ?? $product['gtin14'] ?? $product['gtin12'] ?? $product['mpn'] ?? null),
            $regular, $sale === null || $sale->isEqualTo($regular) ? null : $sale, $effective,
            strtoupper((string) $currency), $this->availability($offer['availability'] ?? ($offer['itemAvailability'] ?? null)),
        );
    }

    /** @return array<int,array> */
    private function blocks(string $html): array
    {
        $out = [];
        if (! preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m)) {
            return $out;
        }
        foreach ($m[1] as $raw) {
            $data = json_decode(html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5), true);
            if (! is_array($data)) {
                continue;
            }
            $items = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);
            foreach ($items as $i) {
                if (is_array($i)) {
                    $out[] = $i;
                }
            }
        }

        return $out;
    }

    private function findProduct(array $items): ?array
    {
        foreach ($items as $i) {
            $types = (array) ($i['@type'] ?? []);
            if (in_array('Product', $types, true)) {
                return $i;
            }
        }
        foreach ($items as $i) {
            if (in_array('ProductGroup', (array) ($i['@type'] ?? []), true)) {
                $v = $i['hasVariant'][0] ?? null;

                return is_array($v) ? $v + ['name' => $i['name'] ?? null] : $i;
            }
        }

        return null;
    }

    private function firstOffer(mixed $offers): ?array
    {
        if (! is_array($offers)) {
            return null;
        }
        if (array_is_list($offers)) {
            // several offers: use the lowest priced one that is in stock, else the first
            $best = null;
            foreach ($offers as $o) {
                if (! is_array($o)) {
                    continue;
                }
                $best ??= $o;
                if ($this->availability($o['availability'] ?? null) === 'in_stock') {
                    return $o;
                }
            }

            return $best;
        }
        if (($offers['@type'] ?? '') === 'AggregateOffer' && isset($offers['lowPrice'])) {
            return $offers + ['price' => $offers['lowPrice']];
        }

        return $offers;
    }

    /** @return array{0:?BigDecimal,1:?BigDecimal} regular, sale */
    private function prices(array $offer): array
    {
        $spec = $offer['priceSpecification'] ?? null;
        if (is_array($spec) && array_is_list($spec)) {
            $list = $sale = null;
            foreach ($spec as $s) {
                $type = strtolower((string) ($s['priceType'] ?? ''));
                $p = $this->num($s['price'] ?? null);
                if ($p === null) {
                    continue;
                }
                if (str_contains($type, 'list') || str_contains($type, 'strikethrough') || str_contains($type, 'msrp')) {
                    $list = $p;
                } else {
                    $sale ??= $p;
                }
            }
            if ($sale !== null || $list !== null) {
                return [$list ?? $sale, $sale];
            }
        }
        $price = $this->num($offer['price'] ?? null) ?? (is_array($spec) ? $this->num($spec['price'] ?? null) : null);

        return [$price, null];
    }

    private function num(mixed $v): ?BigDecimal
    {
        if ($v === null || $v === '' || is_array($v)) {
            return null;
        }
        $s = preg_replace('/[^0-9.]/', '', str_replace(',', '', (string) $v));
        if ($s === '' || $s === '.') {
            return null;
        }
        try {
            $d = Money::d($s);
        } catch (\Throwable) {
            return null;
        }

        return $d->isPositive() ? $d : null;
    }

    private function availability(mixed $v): string
    {
        $v = strtolower(is_array($v) ? '' : (string) $v);
        return match (true) {
            str_contains($v, 'instock') || str_contains($v, 'limitedavailability') || str_contains($v, 'onlineonly') => 'in_stock',
            str_contains($v, 'outofstock') || str_contains($v, 'soldout') || str_contains($v, 'discontinued') => 'out_of_stock',
            str_contains($v, 'preorder') || str_contains($v, 'presale') || str_contains($v, 'backorder') => 'preorder',
            default => 'unknown',
        };
    }

    private function str(mixed $v): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5));

        return $s === '' ? null : mb_substr($s, 0, 500);
    }
}
