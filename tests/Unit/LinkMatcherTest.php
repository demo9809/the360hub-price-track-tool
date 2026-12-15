<?php

namespace Tests\Unit;

use App\Services\Monitoring\LinkMatcher;
use PHPUnit\Framework\TestCase;

class LinkMatcherTest extends TestCase
{
    private function assess(string $ours, string $theirs): array
    {
        return (new LinkMatcher)->assess($ours, $theirs);
    }

    public function test_a56_against_a66_is_a_mismatch(): void
    {
        $r = $this->assess('Samsung Galaxy A56 5G 256GB 8GB RAM Graphite smartphone middle east version', 'samsung a66 5g smartphone 8gb ram awesome graphite 256 gb');
        $this->assertSame('mismatched', $r['status']);
    }

    public function test_plus_model_against_base_model_is_a_mismatch(): void
    {
        $r = $this->assess('Samsung Galaxy S26+ 5G 256GB 12GB RAM Black', 'Samsung Galaxy S26 5G Smartphone 12GB 256GB Dual SIM Black');
        $this->assertSame('mismatched', $r['status']);
        $this->assertStringContainsString('plus', implode(' ', $r['notes']));
    }

    public function test_different_storage_is_a_mismatch(): void
    {
        $r = $this->assess('Sony PlayStation 5 Pro Digital Edition White 1tb 4k gaming', 'Sony PlayStation PS5 Pro 2TB Digital Console CFI-7021B01Y');
        $this->assertSame('mismatched', $r['status']);
    }

    public function test_iphone_17_against_17e_is_a_mismatch(): void
    {
        $r = $this->assess('Apple iPhone 17 256GB White', 'Apple iPhone 17e 256GB 5G Smartphone White');
        $this->assertSame('mismatched', $r['status']);
    }

    public function test_different_asus_model_code_is_a_mismatch(): void
    {
        $r = $this->assess('ASUS TUF A15 FA506NCG-HN330AR Ryzen 7 8845HS 16GB RAM 512GB SSD RTX 3050', 'ASUS TUF Gaming A15 Laptop FA506NCR-HN044W AMD Ryzen 7 7435HS 16GB RAM 512GB SSD RTX 3050');
        $this->assertSame('mismatched', $r['status']);
    }

    public function test_clear_match_is_high_confidence(): void
    {
        $r = $this->assess('Apple iPhone 17 Pro Max 256GB Deep Blue', 'Apple iPhone 17 Pro Max 256GB Storage, Deep Blue - UAE Version');
        $this->assertSame('high_confidence', $r['status']);
    }

    public function test_samsung_ultra_match_with_extra_words(): void
    {
        $r = $this->assess('Samsung Galaxy S26 Ultra 5G 256GB 12GB RAM Black', 'Samsung Galaxy S26 Ultra 5G Smartphone Dual SIM 12GB RAM 256GB Black');
        $this->assertSame('high_confidence', $r['status']);
    }

    public function test_colour_or_version_wording_differences_need_review_not_a_guess(): void
    {
        $this->assertSame('needs_review', $this->assess('Samsung Galaxy Watch9 44mm Bluetooth Black', 'Samsung Galaxy Watch9 44mm Bluetooth Graphite')['status']);
        $this->assertSame('needs_review', $this->assess('Apple iPhone 17 256GB eSIM Version White', 'Apple iPhone 17 256GB White UAE Version')['status']);
    }

    public function test_code_that_extends_another_still_matches(): void
    {
        $r = $this->assess('ASUS Vivobook 15 X1504VA Core 7 150U 16GB 512GB Quiet Blue', 'ASUS Vivobook 15 X1504VAP-BQ715WL Core 7 150U 16GB RAM 512GB Quiet Blue');
        $this->assertNotSame('mismatched', $r['status']);
    }

    public function test_digi_and_digital_are_the_same_word(): void
    {
        $r = $this->assess('Sony PlayStation 5 Pro Digital Edition White', 'ps5 pro digi standalone white');
        $this->assertNotSame('mismatched', $r['status']);
    }

    public function test_url_text_uses_the_product_slug(): void
    {
        $this->assertSame('apple iphone 17 smartphone', LinkMatcher::urlText('https://www.virginmegastore.ae/en/electronics/apple-iphone-17-smartphone/p/1049609'));
        $this->assertSame('apple iphone 17 smartphone white 256 gb', LinkMatcher::urlText('https://www.jumbo.ae/apple-iphone-17-smartphone-white-256-gb.html'));
    }
}
