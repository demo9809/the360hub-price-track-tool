<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\User;
use App\Services\Pricing\RecommendationService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support;
use Tests\TestCase;

class AccessAndPagesTest extends TestCase
{
    use RefreshDatabase, Support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCompetitors();
    }

    private function sample(): Product
    {
        $this->connectWoo();
        $p = $this->product(['woo_product_id' => 501]);
        $this->cost($p, '3517.77');
        foreach ([['virgin-megastore', '4300', 'a'], ['ecity', '4350', 'b'], ['jumbo', '4400', 'c']] as [$slug, $price, $k]) {
            $this->priced($this->link($p, $slug, "https://example-{$k}.test/p/{$k}"), $price);
        }
        app(RecommendationService::class)->recalculate($p);

        return $p->fresh();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        foreach (['/', '/products', '/recommendations', '/settings', '/users'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->get('/login')->assertOk()->assertSee('Log in');
    }

    public function test_search_finds_tracked_products_and_needs_a_login(): void
    {
        $p = $this->sample();
        $this->getJson('/search?q=a')->assertUnauthorized();
        $admin = $this->user('admin');
        $needle = mb_substr($p->name, 0, 4);
        $this->actingAs($admin)->getJson('/search?q='.urlencode($needle))->assertOk()->assertJsonPath('products.0.id', $p->id);
        $this->actingAs($admin)->getJson('/search?q=')->assertOk()->assertJsonPath('products', []);
        $this->actingAs($admin)->getJson('/search?q=zzzzqqqq')->assertOk()->assertJsonPath('products', []);
    }

    public function test_the_desk_lists_the_queue_and_opens_a_chosen_product(): void
    {
        $p = $this->sample();
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/?show=all')->assertOk()->assertSee($p->name);
        $this->actingAs($admin)->get("/?show=all&p={$p->id}")->assertOk()->assertSee('Approve and publish', false)->assertSee('Minimum safe price');
        $this->actingAs($admin)->get('/?p=999999')->assertRedirect('/');
    }

    public function test_the_desk_opens_and_lists_recent_market_moves(): void
    {
        $p = $this->sample();
        $link = $p->links()->first();
        \App\Models\PriceHistory::create([
            'competitor_link_id' => $link->id, 'checked_at' => now(), 'source' => 'auto', 'regular_price' => '4250', 'effective_price' => '4250',
            'currency' => 'AED', 'availability' => 'in_stock', 'change_type' => 'decrease', 'previous_effective_price' => '4300', 'is_suspect' => false,
        ]);
        $this->actingAs($this->user('admin'))->get('/')->assertOk()->assertSee('Recent market moves')->assertSee($p->name);
    }

    public function test_login_works_for_active_users_and_fails_for_inactive_or_wrong_password(): void
    {
        $u = User::factory()->create(['email' => 'a@b.test', 'password' => 'correct-horse-123', 'role' => 'manager', 'is_active' => true]);
        $this->post('/login', ['email' => 'a@b.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'A@B.test', 'password' => 'correct-horse-123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $u->update(['is_active' => false]);
        $this->post('/login', ['email' => 'a@b.test', 'password' => 'correct-horse-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_every_page_opens_for_an_administrator(): void
    {
        $p = $this->sample();
        $admin = $this->user('admin');
        ActivityLog::record('test', $p);
        $urls = ['/', '/products', "/products/{$p->id}", '/products-add', "/?p={$p->id}", '/?show=all', '/search?q=a', '/price-updates', '/competitors', '/alerts',
            '/settings', '/users', '/activity', '/import', '/export/comparison.csv', '/export/comparison.xlsx'];
        $this->resetHttp();
        Http::fake(['shop.test/*' => Http::response([], 200)]);
        foreach ($urls as $u) {
            $this->actingAs($admin)->get($u)->assertOk();
        }
    }

    public function test_a_viewer_can_look_but_not_change_and_never_sees_costs(): void
    {
        $p = $this->sample();
        $viewer = $this->user('viewer');
        $this->actingAs($viewer)->get("/products/{$p->id}")->assertOk()->assertDontSee('3,517.77')->assertDontSee('3517.77');
        $this->actingAs($viewer)->get("/?p={$p->id}")->assertOk()->assertDontSee('3,517.77')->assertDontSee('3517.77');
        $this->actingAs($viewer)->get('/recommendations')->assertRedirect('/');
        $this->actingAs($viewer)->get('/settings')->assertOk();
        foreach (['/products-add', '/import'] as $u) {
            $this->actingAs($viewer)->get($u)->assertForbidden();
        }
        foreach (['/users', '/activity'] as $u) {
            $this->actingAs($viewer)->get($u)->assertForbidden();
        }
        $this->actingAs($viewer)->post("/products/{$p->id}/costs", ['supplier_name' => 'x', 'purchase_price' => 1, 'quoted_at' => '2026-12-15'])->assertForbidden();
        $this->actingAs($viewer)->post('/settings/pricing', [])->assertForbidden();
        $this->actingAs($viewer)->post("/products/{$p->id}/recalculate")->assertForbidden();
    }

    public function test_a_manager_can_work_with_prices_but_not_users_or_settings(): void
    {
        $p = $this->sample();
        $m = $this->user('manager');
        $this->actingAs($m)->get("/products/{$p->id}")->assertOk()->assertSee('3,517.77');
        $this->actingAs($m)->get('/users')->assertForbidden();
        $this->actingAs($m)->post('/settings/woo', ['woo_url' => 'https://x.test'])->assertForbidden();
        $this->actingAs($m)->post("/products/{$p->id}/costs", ['supplier_name' => 'Acme', 'purchase_price' => '3600', 'shipping_cost' => 0, 'other_cost' => 0, 'quoted_at' => now()->toDateString()])->assertRedirect();
        $this->assertSame('3600.00', $p->costs()->where('is_current', true)->first()->purchase_price);
    }

    public function test_an_administrator_manages_users_and_secret_settings_are_never_shown(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/users', ['name' => 'Sara', 'email' => 'sara@x.test', 'role' => 'manager', 'password' => 'a-long-password-1'])->assertRedirect();
        $this->assertSame('manager', User::where('email', 'sara@x.test')->first()->role);
        $this->actingAs($admin)->post('/settings/woo', ['woo_url' => 'https://shop.test', 'woo_consumer_key' => 'ck_SECRETKEY123', 'woo_consumer_secret' => 'cs_SECRETSECRET456'])->assertRedirect();
        $this->assertSame('cs_SECRETSECRET456', app(Settings::class)->string('woo.consumer_secret'));
        $this->assertDatabaseMissing('settings', ['value' => 'cs_SECRETSECRET456']);
        $this->actingAs($admin)->get('/settings')->assertOk()->assertDontSee('SECRETSECRET456')->assertDontSee('SECRETKEY123');
    }

    public function test_the_last_administrator_cannot_be_locked_out(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post("/users/{$admin->id}", ['name' => $admin->name, 'role' => 'viewer', 'is_active' => 1])->assertSessionHas('error');
        $this->assertSame('admin', $admin->fresh()->role);
    }
}
