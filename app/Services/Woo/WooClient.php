<?php

namespace App\Services\Woo;

use App\Models\Product;
use App\Services\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The only code that talks to WooCommerce. Credentials never leave the server. */
class WooClient
{
    public function __construct(private Settings $s) {}

    public function configured(): bool
    {
        return $this->s->isSet('woo.url') && $this->s->isSet('woo.consumer_key') && $this->s->isSet('woo.consumer_secret');
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw new WooException('WooCommerce is not connected yet. Add the store address and API keys in Settings.');
        }

        return Http::withBasicAuth($this->s->string('woo.consumer_key'), $this->s->string('woo.consumer_secret'))
            ->acceptJson()->timeout(25)->retry(2, 500, throw: false)
            ->withHeaders(['User-Agent' => 'The360Hub-PriceIntelligence/1.0']);
    }

    private function base(): string
    {
        return rtrim($this->s->string('woo.url'), '/').'/wp-json/wc/v3';
    }

    private function call(string $method, string $path, array $query = [], array $json = []): Response
    {
        try {
            $r = $this->http()->send($method, $this->base().$path, $method === 'GET' ? ['query' => $query] : ['json' => $json, 'query' => $query]);
        } catch (ConnectionException $e) {
            throw new WooException('Could not reach the store. Check the address and that the site is online.');
        }
        if ($r->status() === 401 || $r->status() === 403) {
            throw new WooException('WooCommerce refused the API keys (HTTP '.$r->status().'). Check the key and secret and that the key has '.($method === 'GET' ? 'Read' : 'Read/Write').' access.');
        }
        if ($r->status() === 404) {
            throw new WooException('Not found in WooCommerce (HTTP 404). Check the store address, and that permalinks and the REST API are enabled.');
        }
        if (! $r->successful()) {
            $msg = $r->json('message') ?: 'HTTP '.$r->status();
            throw new WooException('WooCommerce reported an error: '.$msg);
        }

        return $r;
    }

    /** @return array{ok:bool,message:string,total?:int} */
    public function test(): array
    {
        try {
            $r = $this->call('GET', '/products', ['per_page' => 1]);
        } catch (WooException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $warn = str_starts_with($this->s->string('woo.url'), 'http://') ? ' Warning: the address uses http, so the keys travel unencrypted. Use https.' : '';

        return ['ok' => true, 'message' => 'Connected. The store has '.(int) $r->header('X-WP-Total').' products (only the ones you pick are tracked).'.$warn, 'total' => (int) $r->header('X-WP-Total')];
    }

    /** @return array<int,array> */
    public function search(string $term, int $page = 1): array
    {
        $r = $this->call('GET', '/products', ['search' => $term, 'per_page' => 20, 'page' => $page, 'status' => 'publish']);

        return array_map([$this, 'normalize'], $r->json() ?? []);
    }

    public function findBySlug(string $slug): ?array
    {
        $r = $this->call('GET', '/products', ['slug' => $slug, 'per_page' => 1]);
        $d = $r->json()[0] ?? null;

        return $d ? $this->normalize($d) : null;
    }

    public function product(int $id): ?array
    {
        try {
            return $this->normalize($this->call('GET', "/products/{$id}")->json());
        } catch (WooException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }
            throw $e;
        }
    }

    /** @return array<int,array> */
    public function variations(int $productId): array
    {
        $r = $this->call('GET', "/products/{$productId}/variations", ['per_page' => 100]);

        return array_map([$this, 'normalize'], $r->json() ?? []);
    }

    public function variation(int $productId, int $variationId): ?array
    {
        try {
            return $this->normalize($this->call('GET', "/products/{$productId}/variations/{$variationId}")->json());
        } catch (WooException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }
            throw $e;
        }
    }

    /** Live data for one tracked product or variation. */
    public function fetchFor(Product $p): ?array
    {
        return $p->woo_variation_id ? $this->variation($p->woo_product_id, $p->woo_variation_id) : $this->product($p->woo_product_id);
    }

    /**
     * Writes one price. Returns [httpStatus, body]. Field is regular_price or sale_price.
     *
     * @return array{0:int,1:array}
     */
    public function updatePrice(Product $p, string $price, string $field): array
    {
        $path = $p->woo_variation_id ? "/products/{$p->woo_product_id}/variations/{$p->woo_variation_id}" : "/products/{$p->woo_product_id}";
        $r = $this->call('PUT', $path, [], [$field => $price]);

        return [$r->status(), $r->json() ?? []];
    }

    public function normalize(array $d): array
    {
        $cat = $d['categories'][0]['name'] ?? null;
        $brand = null;
        foreach (($d['attributes'] ?? []) as $a) {
            if (strtolower((string) ($a['name'] ?? '')) === 'brand') {
                $brand = $a['options'][0] ?? ($a['option'] ?? null);
            }
        }
        $regular = $d['regular_price'] ?? '';
        $sale = $d['sale_price'] ?? '';

        return [
            'id' => (int) $d['id'], 'parent_id' => (int) ($d['parent_id'] ?? 0), 'type' => $d['type'] ?? 'variation',
            'name' => html_entity_decode((string) ($d['name'] ?? ''), ENT_QUOTES | ENT_HTML5),
            'sku' => (string) ($d['sku'] ?? ''), 'slug' => (string) ($d['slug'] ?? ''), 'permalink' => (string) ($d['permalink'] ?? ''),
            'regular' => $regular !== '' ? (string) $regular : null, 'sale' => $sale !== '' ? (string) $sale : null,
            'stock' => $d['stock_status'] ?? null, 'status' => $d['status'] ?? 'publish', 'category' => $cat, 'brand' => $brand,
            'attributes' => array_map(fn ($a) => ($a['name'] ?? '').': '.($a['option'] ?? ''), $d['attributes'] ?? []),
        ];
    }
}
