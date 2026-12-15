<?php

namespace Tests\Unit;

use App\Services\Monitoring\Extractors\JsonLdExtractor;
use App\Services\Monitoring\Extractors\ShopifyJsonExtractor;
use PHPUnit\Framework\TestCase;

class ExtractorTest extends TestCase
{
    private function page(array $ld): string
    {
        return '<html><script type="application/ld+json">'.json_encode($ld).'</script></html>';
    }

    public function test_virgin_style_price_specification(): void
    {
        // shape seen on virginmegastore.ae product pages
        $r = (new JsonLdExtractor)->extract($this->page(['@type' => 'Product', 'name' => 'Nintendo Switch 2', 'sku' => '1139872', 'brand' => 'NINTENDO',
            'offers' => ['@type' => 'Offer', 'availability' => 'https://schema.org/InStock', 'priceSpecification' => ['@type' => 'PriceSpecification', 'price' => '2199.0', 'priceCurrency' => 'AED']]]));
        $this->assertTrue($r->ok());
        $this->assertSame('2199.0', (string) $r->effective);
        $this->assertSame('AED', $r->currency);
        $this->assertSame('in_stock', $r->availability);
        $this->assertSame('1139872', $r->sku);
    }

    public function test_jumbo_style_out_of_stock_keeps_the_price_but_marks_it_unavailable(): void
    {
        $r = (new JsonLdExtractor)->extract($this->page(['@type' => 'Product', 'name' => 'Controller', 'sku' => 'X',
            'offers' => ['@type' => 'Offer', 'availability' => 'https://schema.org/OutOfStock', 'price' => 379, 'priceCurrency' => 'AED']]));
        $this->assertTrue($r->ok());
        $this->assertSame('379', (string) $r->effective);
        $this->assertSame('out_of_stock', $r->availability);
    }

    public function test_graph_wrapper_and_list_of_offers(): void
    {
        $r = (new JsonLdExtractor)->extract($this->page(['@graph' => [['@type' => 'WebSite'], ['@type' => ['Product'], 'name' => 'A', 'offers' => [
            ['price' => '10', 'availability' => 'OutOfStock'], ['price' => '12', 'availability' => 'InStock']]]]]));
        $this->assertSame('12', (string) $r->effective);
    }

    public function test_list_price_and_sale_price_specifications(): void
    {
        $r = (new JsonLdExtractor)->extract($this->page(['@type' => 'Product', 'name' => 'A', 'offers' => ['availability' => 'InStock', 'priceSpecification' => [
            ['price' => '1000', 'priceType' => 'https://schema.org/ListPrice'], ['price' => '900']]]]));
        $this->assertSame('1000', (string) $r->regular);
        $this->assertSame('900', (string) $r->sale);
        $this->assertSame('900', (string) $r->effective);
    }

    public function test_missing_price_is_a_failure_never_zero(): void
    {
        $x = new JsonLdExtractor;
        foreach ([
            $this->page(['@type' => 'Product', 'name' => 'A', 'offers' => ['availability' => 'InStock']]),
            $this->page(['@type' => 'Product', 'name' => 'A', 'offers' => ['price' => '', 'availability' => 'InStock']]),
            $this->page(['@type' => 'Product', 'name' => 'A', 'offers' => ['price' => '0']]),
            '<html>no data</html>',
        ] as $html) {
            $r = $x->extract($html);
            $this->assertFalse($r->ok());
            $this->assertNull($r->effective);
        }
    }

    public function test_shopify_json_converts_fils_and_detects_a_promotion(): void
    {
        $x = new ShopifyJsonExtractor;
        $plain = $x->extract(json_encode(['title' => 'iPhone', 'variants' => [['id' => 1, 'sku' => 'S', 'barcode' => '195950638271', 'price' => 509900, 'compare_at_price' => 509900, 'available' => true]]]));
        $this->assertSame('5099.00', (string) $plain->effective);
        $this->assertNull($plain->sale);
        $this->assertSame('195950638271', $plain->gtin);
        $promo = $x->extract(json_encode(['title' => 'iPhone', 'variants' => [['id' => 1, 'price' => 479900, 'compare_at_price' => 509900, 'available' => false]]]));
        $this->assertSame('5099.00', (string) $promo->regular);
        $this->assertSame('4799.00', (string) $promo->sale);
        $this->assertSame('4799.00', (string) $promo->effective);
        $this->assertSame('out_of_stock', $promo->availability);
    }

    public function test_shopify_with_several_variants_needs_a_variant_in_the_link(): void
    {
        $json = json_encode(['title' => 'Phone', 'variants' => [['id' => 11, 'price' => 100000, 'available' => true, 'title' => '128GB'], ['id' => 12, 'price' => 120000, 'available' => true, 'title' => '256GB']]]);
        $x = new ShopifyJsonExtractor;
        $this->assertFalse($x->extract($json)->ok());
        $r = $x->extract($json, '12');
        $this->assertSame('1200.00', (string) $r->effective);
        $this->assertSame('Phone - 256GB', $r->title);
        $this->assertSame('12', ShopifyJsonExtractor::variantFromUrl('https://e.ae/products/p?variant=12'));
    }

    public function test_shopify_json_url(): void
    {
        $this->assertSame('https://ecityuae.ae/products/apple-iphone-17.js', ShopifyJsonExtractor::jsonUrl('https://ecityuae.ae/products/apple-iphone-17?utm=1'));
        $this->assertNull(ShopifyJsonExtractor::jsonUrl('https://ecityuae.ae/collections/x'));
    }
}
