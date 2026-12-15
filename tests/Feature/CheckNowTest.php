<?php

namespace Tests\Feature;

use App\Models\CompetitorLink;
use App\Models\PriceHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support;
use Tests\TestCase;

class CheckNowTest extends TestCase
{
    use RefreshDatabase, Support;

    public function test_the_check_now_button_walks_through_every_link_one_per_site_at_a_time(): void
    {
        $this->seedCompetitors();
        $p = $this->product();
        $this->link($p, 'virgin-megastore', 'https://www.virginmegastore.ae/en/a/p/1');
        $this->link($p, 'virgin-megastore', 'https://www.virginmegastore.ae/en/b/p/2');
        $this->link($p, 'jumbo', 'https://www.jumbo.ae/x/1');
        $this->resetHttp();
        Http::fake([
            '*/robots.txt' => Http::response(''),
            '*' => Http::response($this->ldHtml('Apple iPhone 17 Pro Max 256GB Deep Blue', '4399')),
        ]);
        $user = $this->user('manager');

        $first = $this->actingAs($user)->postJson(route('check.batch'))->assertOk()->json();
        $this->assertSame(3, $first['total']);
        $this->assertSame(2, $first['ok'] + $first['failed'], 'one link per competitor in one call');
        $this->assertSame(1, $first['remaining']);
        $this->assertFalse($first['finished']);

        $second = $this->actingAs($user)->postJson(route('check.batch'), ['since' => $first['since'], 'total' => $first['total']])->assertOk()->json();
        $this->assertSame(0, $second['remaining']);
        $this->assertTrue($second['finished']);
        $this->assertSame(0, CompetitorLink::whereNull('last_checked_at')->count());
        $this->assertSame(3, PriceHistory::count());
    }

    public function test_a_failing_site_does_not_make_the_button_loop_forever(): void
    {
        $this->seedCompetitors();
        $p = $this->product();
        $this->link($p, 'jumbo', 'https://www.jumbo.ae/x/1');
        $this->resetHttp();
        Http::fake(['*' => Http::response('nope', 500)]);
        $r = $this->actingAs($this->user('manager'))->postJson(route('check.batch'))->assertOk()->json();
        $this->assertTrue($r['finished']);
        $this->assertSame(1, $r['failed']);
    }

    public function test_a_viewer_cannot_use_it(): void
    {
        $this->actingAs($this->user('viewer'))->postJson(route('check.batch'))->assertForbidden();
    }
}
