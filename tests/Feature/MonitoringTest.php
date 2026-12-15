<?php

namespace Tests\Feature;

use App\Jobs\CheckLinkJob;
use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\PriceHistory;
use App\Services\Monitoring\PriceChecker;
use App\Services\Monitoring\RobotsChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase, Support;

    private const VIRGIN = 'https://www.virginmegastore.ae/en/electronics/apple-iphone-17-pro-max-smartphone-256gb-esim-version---deep-blue/p/1049629';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCompetitors();
    }

    private function fakeVirgin(string $price, string $stock = 'InStock'): void
    {
        $this->resetHttp();
        Http::fake([
            'www.virginmegastore.ae/robots.txt' => Http::response("User-agent: *\nDisallow: /en/cart\nDisallow: /*?*q=\n"),
            'www.virginmegastore.ae/*' => Http::response($this->ldHtml('Apple iPhone 17 Pro Max Smartphone 256GB eSIM Version - Deep Blue', $price, $stock)),
        ]);
    }

    public function test_a_good_check_records_history_and_updates_the_link(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN, ['match_status' => 'needs_review']);
        $this->fakeVirgin('4399.0');

        $this->assertSame('ok', app(PriceChecker::class)->check($l));

        $l->refresh();
        $this->assertSame('4399.00', (string) $l->last_effective_price);
        $this->assertSame('ok', $l->last_status);
        $this->assertNotNull($l->last_success_at);
        $this->assertSame(1, PriceHistory::count());
        $this->assertSame('first', PriceHistory::first()->change_type);
        $this->assertSame('high_confidence', $l->match_status, 'the page title matches our product');
        $this->assertNotNull($l->next_check_at);
    }

    public function test_history_rows_can_never_be_changed_or_deleted(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        $this->fakeVirgin('4399');
        app(PriceChecker::class)->check($l);
        $h = PriceHistory::first();
        $this->expectException(\LogicException::class);
        $h->update(['effective_price' => 1]);
    }

    public function test_a_failed_check_keeps_the_last_good_price_and_never_stores_zero(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        $this->fakeVirgin('4399');
        $checker = app(PriceChecker::class);
        $checker->check($l);
        $okAt = $l->fresh()->last_success_at;

        $this->resetHttp();
        Http::fake(['www.virginmegastore.ae/robots.txt' => Http::response(''), 'www.virginmegastore.ae/*' => Http::response('<html><body>'.str_repeat('x', 30000).'</body></html>')]);
        $this->assertSame('parse_failed', $checker->check($l->fresh()));

        $l->refresh();
        $this->assertSame('4399.00', (string) $l->last_effective_price, 'last good price is kept');
        $this->assertEquals($okAt, $l->last_success_at);
        $this->assertSame('parse_failed', $l->last_status);
        $this->assertSame(1, $l->consecutive_failures);
        $this->assertSame(1, PriceHistory::count(), 'no history row for a failed check');
        $this->assertSame(0, PriceHistory::where('effective_price', '<=', 0)->count());
    }

    public function test_changes_are_detected_and_big_moves_raise_an_alert(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        $checker = app(PriceChecker::class);
        $this->fakeVirgin('4400');
        $checker->check($l);
        $this->fakeVirgin('4300');
        $checker->check($l->fresh());
        $this->assertSame('decrease', PriceHistory::orderByDesc('id')->first()->change_type);
        $this->assertDatabaseHas('alerts', ['type' => 'price_decrease', 'product_id' => $p->id]);
        $this->fakeVirgin('4300', 'OutOfStock');
        $checker->check($l->fresh());
        $this->assertSame('unavailable', PriceHistory::orderByDesc('id')->first()->change_type);
        $this->fakeVirgin('4300');
        $checker->check($l->fresh());
        $this->assertSame('back_in_stock', PriceHistory::orderByDesc('id')->first()->change_type);
    }

    public function test_a_huge_jump_is_held_until_confirmed_by_a_second_reading(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        $checker = app(PriceChecker::class);
        $this->fakeVirgin('4400');
        $checker->check($l);
        $this->fakeVirgin('440');
        $checker->check($l->fresh());
        $l->refresh();
        $this->assertTrue($l->last_is_suspect);
        $this->assertSame('4400.00', (string) $l->last_effective_price, 'the suspect price is not used');
        $checker->check($l->fresh()); // same new price again: confirmed
        $l->refresh();
        $this->assertFalse($l->last_is_suspect);
        $this->assertSame('440.00', (string) $l->last_effective_price);
    }

    public function test_a_price_in_another_currency_is_rejected(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        Http::fake(['www.virginmegastore.ae/robots.txt' => Http::response(''), 'www.virginmegastore.ae/*' => Http::response($this->ldHtml('X', '1200', 'InStock', 'USD'))]);
        $this->assertSame('validation_failed', app(PriceChecker::class)->check($l));
        $this->assertSame(0, PriceHistory::count());
    }

    public function test_a_bot_check_is_reported_and_never_bypassed(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        Http::fake(['www.virginmegastore.ae/robots.txt' => Http::response(''), 'www.virginmegastore.ae/*' => Http::response('<html><title>Just a moment...</title>Enable JavaScript and cookies to continue</html>', 403)]);
        $checker = app(PriceChecker::class);
        $this->assertSame('blocked', $checker->check($l));
        $c = Competitor::where('slug', 'virgin-megastore')->first();
        $this->assertSame(1, $c->consecutive_failures);
        // two more blocks pause the competitor and raise one alert
        $checker->check($l->fresh());
        $checker->check($l->fresh());
        $c->refresh();
        $this->assertTrue($c->isPaused());
        $this->assertSame('blocked', $c->health_status);
        $this->assertSame(1, \App\Models\Alert::where('type', 'competitor_blocked')->count());
        Http::assertSentCount(4); // robots once (cached) + 3 page requests: only plain requests were made
        // while paused nothing is requested
        $this->resetHttp();
        Http::fake();
        $this->assertSame('paused', $checker->check($l->fresh()));
        Http::assertNothingSent();
    }

    public function test_robots_txt_disallow_is_respected(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', 'https://www.virginmegastore.ae/en/cart/x');
        Http::fake(['www.virginmegastore.ae/robots.txt' => Http::response("User-agent: *\nDisallow: /en/cart\n"), 'www.virginmegastore.ae/*' => Http::response($this->ldHtml('X', '10'))]);
        $this->assertSame('blocked_by_robots', app(PriceChecker::class)->check($l));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/en/cart/x'));
    }

    public function test_a_link_on_another_site_is_refused(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', 'http://169.254.169.254/latest/meta-data/');
        Http::fake();
        $this->assertSame('http_error', app(PriceChecker::class)->check($l));
        Http::assertNothingSent();
    }

    public function test_robots_rules_parse_like_the_real_files(): void
    {
        $r = new RobotsChecker;
        // modelled on jumbo.ae: blocks the GuzzleHttp agent, and some paths for everyone else
        $rules = $r->parse("User-agent: GuzzleHttp\nDisallow: /\n\nUser-agent: *\nDisallow: /checkout/\nDisallow: /search?q=\nDisallow: /*.php$\nAllow: /checkout/help\n");
        $this->assertTrue($r->evaluate($rules, '/apple-iphone-17.html'));
        $this->assertFalse($r->evaluate($rules, '/checkout/cart'));
        $this->assertTrue($r->evaluate($rules, '/checkout/help'));
        $this->assertFalse($r->evaluate($rules, '/search?q=phone'));
        $this->assertFalse($r->evaluate($rules, '/x/index.php'));
        $this->assertTrue($r->evaluate($rules, '/x/index.php5'));
        $this->assertTrue($r->evaluate(['unavailable' => false, 'rules' => []], '/anything'));
        $this->assertFalse($r->evaluate(['unavailable' => true, 'rules' => []], '/anything'));
    }

    public function test_ecity_shopify_json_is_used_first(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'ecity', 'https://ecityuae.ae/products/apple-iphone-17-pro-max-256gb-storage-deep-blue-uae-version');
        Http::fake([
            'ecityuae.ae/robots.txt' => Http::response("User-agent: *\nDisallow: /admin/\nAllow: /products/\n"),
            'ecityuae.ae/products/apple-iphone-17-pro-max-256gb-storage-deep-blue-uae-version.js' => Http::response($this->shopifyJson('Apple iPhone 17 Pro Max 256GB Storage, Deep Blue - UAE Version', 439900, 459900)),
        ]);
        $this->assertSame('ok', app(PriceChecker::class)->check($l));
        $l->refresh();
        $this->assertSame('4399.00', (string) $l->last_effective_price);
        $this->assertSame('4599.00', (string) $l->last_regular_price);
        $this->assertSame('4399.00', (string) $l->last_sale_price);
    }

    public function test_manual_entry_is_recorded_as_manual_and_used_like_any_price(): void
    {
        $p = $this->product();
        $l = $this->link($p, 'virgin-megastore', self::VIRGIN);
        app(PriceChecker::class)->recordManual($l, '4350', null, 'in_stock', $this->user());
        $this->assertSame('manual', PriceHistory::first()->source);
        $this->assertSame('4350.00', (string) $l->fresh()->last_effective_price);
    }

    public function test_dispatch_queues_only_due_links_of_enabled_competitors(): void
    {
        Queue::fake();
        $p = $this->product();
        $due = $this->link($p, 'virgin-megastore', self::VIRGIN, ['next_check_at' => now()->subMinute()]);
        $this->link($p, 'ecity', 'https://ecityuae.ae/products/a', ['next_check_at' => now()->addHour()]);
        $off = $this->link($p, 'jumbo', 'https://www.jumbo.ae/a.html', ['next_check_at' => null]);
        Competitor::where('slug', 'jumbo')->update(['is_enabled' => false]);
        $this->artisan('monitoring:dispatch-due')->assertSuccessful();
        Queue::assertPushed(CheckLinkJob::class, 1);
        Queue::assertPushed(CheckLinkJob::class, fn ($j) => $j->linkId === $due->id);
    }

    public function test_one_failing_link_does_not_stop_the_others(): void
    {
        $p = $this->product();
        $bad = $this->link($p, 'virgin-megastore', self::VIRGIN);
        $good = $this->link($p, 'jumbo', 'https://www.jumbo.ae/apple-iphone-17-pro-max-smartphone-cosmic-orange-256-gb.html');
        Http::fake([
            'www.virginmegastore.ae/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'),
            'www.jumbo.ae/robots.txt' => Http::response(''),
            'www.jumbo.ae/*' => Http::response($this->ldHtml('Apple iPhone 17 Pro Max 256GB Cosmic Orange', '4399')),
        ]);
        $checker = app(PriceChecker::class);
        $this->assertSame('timeout', $checker->check($bad));
        $this->assertSame('ok', $checker->check($good));
        $this->assertSame('4399.00', (string) $good->fresh()->last_effective_price);
    }
}
