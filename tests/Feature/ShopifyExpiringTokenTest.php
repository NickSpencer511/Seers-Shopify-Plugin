<?php

namespace Tests\Feature;

use App\Support\ShopifyToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Expiring offline tokens (Shopify, Jan 1 2027). In-memory sqlite, Shopify faked: nothing real is contacted.
 */
class ShopifyExpiringTokenTest extends TestCase
{
    private const SHOP = 'test-store.myshopify.com';
    private const TOKEN_URL = 'https://test-store.myshopify.com/admin/oauth/access_token';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.table_user_stores'                => 'user_stores',
            'app.shopify_apikey'                   => 'test-client-id',
            'app.shopify_secret'                   => 'test-client-secret',
            'logging.default'                      => 'null',
            'cache.default'                        => 'array',
        ]);
        DB::purge('sqlite');
        Schema::create('user_stores', function (Blueprint $t) {
            $t->increments('store_user_id');
            $t->string('shop')->nullable();
            $t->string('token')->nullable();
            $t->string('status')->nullable();
            $t->text('refresh_token')->nullable();
            $t->dateTime('token_expires_at')->nullable();
            $t->dateTime('refresh_token_expires_at')->nullable();
        });
    }

    private function store(array $values = []): void
    {
        DB::table('user_stores')->insert(array_merge(['shop' => self::SHOP, 'token' => 'shpat_old', 'status' => '1'], $values));
    }

    private function row(): object
    {
        return DB::table('user_stores')->where('shop', self::SHOP)->first();
    }

    private function tokenResponse(string $access, string $refresh): array
    {
        return ['access_token' => $access, 'expires_in' => 3600, 'refresh_token' => $refresh, 'refresh_token_expires_in' => 7776000, 'scope' => 'read_themes'];
    }

    public function test_old_non_expiring_token_is_used_unchanged(): void
    {
        Http::fake();
        $this->store();
        $this->assertSame('shpat_old', ShopifyToken::valid(self::SHOP, 'shpat_old'));
        Http::assertNothingSent();
    }

    public function test_expiring_token_not_due_is_used_without_renewing(): void
    {
        Http::fake();
        $this->store(['token' => 'shpat_new', 'refresh_token' => 'shprt_1', 'token_expires_at' => date('Y-m-d H:i:s', time() + 3000)]);
        $this->assertSame('shpat_new', ShopifyToken::valid(self::SHOP, 'shpat_new'));
        Http::assertNothingSent();
    }

    public function test_expiring_token_due_is_renewed_and_the_new_pair_saved(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->tokenResponse('shpat_renewed', 'shprt_2'))]);
        $this->store(['token' => 'shpat_new', 'refresh_token' => 'shprt_1', 'token_expires_at' => date('Y-m-d H:i:s', time() + 60)]);

        $this->assertSame('shpat_renewed', ShopifyToken::valid(self::SHOP, 'shpat_new'));

        Http::assertSent(function (Request $r) {
            return $r->url() === self::TOKEN_URL
                && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'shprt_1'
                && $r['client_id'] === 'test-client-id' && $r['client_secret'] === 'test-client-secret';
        });
        $row = $this->row();
        $this->assertSame('shpat_renewed', $row->token);
        $this->assertSame('shprt_2', $row->refresh_token); // rotated refresh token saved
        $this->assertGreaterThan(time() + 3000, strtotime($row->token_expires_at));
    }

    public function test_a_token_the_caller_just_received_is_not_swapped_for_the_saved_one(): void
    {
        Http::fake();
        $this->store(['token' => 'shpat_saved', 'refresh_token' => 'shprt_1', 'token_expires_at' => date('Y-m-d H:i:s', time() - 10)]);
        $this->assertSame('shpat_from_install', ShopifyToken::valid(self::SHOP, 'shpat_from_install'));
        Http::assertNothingSent();
    }

    public function test_failed_renewal_keeps_the_current_token(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_request'], 401)]);
        $this->store(['token' => 'shpat_new', 'refresh_token' => 'shprt_1', 'token_expires_at' => date('Y-m-d H:i:s', time() + 60)]);

        $this->assertSame('shpat_new', ShopifyToken::valid(self::SHOP, 'shpat_new'));
        $this->assertSame('shprt_1', $this->row()->refresh_token);
    }

    public function test_non_shopify_host_is_never_called(): void
    {
        Http::fake();
        DB::table('user_stores')->insert(['shop' => 'evil.example.com', 'token' => 't', 'refresh_token' => 'r', 'token_expires_at' => date('Y-m-d H:i:s', time() - 10)]);
        $this->assertSame('t', ShopifyToken::valid('evil.example.com', 't'));
        $this->assertSame('skipped', ShopifyToken::migrate('evil.example.com'));
        Http::assertNothingSent();
    }

    public function test_migration_exchanges_the_old_token_and_saves_the_expiring_pair(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->tokenResponse('shpat_expiring', 'shprt_1'))]);
        $this->store();

        $this->assertSame('migrated', ShopifyToken::migrate(self::SHOP));

        Http::assertSent(function (Request $r) {
            return $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:token-exchange'
                && $r['subject_token'] === 'shpat_old'
                && $r['subject_token_type'] === 'urn:shopify:params:oauth:token-type:offline-access-token'
                && $r['requested_token_type'] === 'urn:shopify:params:oauth:token-type:offline-access-token'
                && (string) $r['expiring'] === '1';
        });
        $row = $this->row();
        $this->assertSame('shpat_expiring', $row->token);
        $this->assertSame('shprt_1', $row->refresh_token);
        $this->assertSame('skipped', ShopifyToken::migrate(self::SHOP)); // already migrated
    }

    public function test_failed_migration_leaves_the_store_as_it_was(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_subject_token'], 400)]);
        $this->store();
        $this->assertSame('failed', ShopifyToken::migrate(self::SHOP));
        $row = $this->row();
        $this->assertSame('shpat_old', $row->token);
        $this->assertNull($row->refresh_token);
    }

    public function test_command_lists_only_without_run_and_converts_one_store_with_run(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->tokenResponse('shpat_expiring', 'shprt_1'))]);
        $this->store();
        DB::table('user_stores')->insert(['shop' => 'other.myshopify.com', 'token' => 'shpat_other', 'status' => '1']);

        $this->artisan('shopify:migrate-expiring-tokens')->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertNull($this->row()->refresh_token);

        $this->artisan('shopify:migrate-expiring-tokens', ['--shop' => self::SHOP, '--run' => true])->assertExitCode(0);
        $this->assertSame('shprt_1', $this->row()->refresh_token);
        $this->assertNull(DB::table('user_stores')->where('shop', 'other.myshopify.com')->value('refresh_token'));
    }

    public function test_before_the_migration_runs_install_and_api_calls_still_work(): void
    {
        Http::fake();
        Schema::drop('user_stores');
        Schema::create('user_stores', function (Blueprint $t) { // old schema: no new columns
            $t->increments('store_user_id');
            $t->string('shop')->nullable();
            $t->string('token')->nullable();
        });
        DB::table('user_stores')->insert(['shop' => self::SHOP, 'token' => 'shpat_old']);

        $this->assertFalse(ShopifyToken::save(self::SHOP, $this->tokenResponse('shpat_new', 'shprt_1'))); // no exception
        $this->assertSame('shpat_old', ShopifyToken::valid(self::SHOP, 'shpat_old'));
        Http::assertNothingSent();
    }

    public function test_install_response_without_refresh_token_clears_old_refresh_fields(): void
    {
        $this->store(['token' => 'shpat_x', 'refresh_token' => 'shprt_old', 'token_expires_at' => date('Y-m-d H:i:s', time() + 100)]);
        ShopifyToken::save(self::SHOP, ['access_token' => 'shpat_plain']);
        $row = $this->row();
        $this->assertSame('shpat_plain', $row->token);
        $this->assertNull($row->refresh_token);
        $this->assertNull($row->token_expires_at);
    }

    private function when(string $when): string
    {
        return date('Y-m-d H:i:s', strtotime($when));
    }

    /** A converted store whose access token ran out long ago. */
    private function quietStore(string $refreshUntil, string $shop = self::SHOP): void
    {
        $this->store(['shop' => $shop, 'token' => 'shpat_new', 'refresh_token' => 'shprt_1', 'token_expires_at' => $this->when('-40 days'), 'refresh_token_expires_at' => $this->when($refreshUntil)]);
    }

    private function fakeShopify(int $adminStatus, $tokenAnswer): void
    {
        Http::fake([self::TOKEN_URL => $tokenAnswer, '*/shop.json' => Http::response([], $adminStatus)]);
    }

    public function test_daily_renewal_renews_only_quiet_converted_stores_for_a_new_90_days(): void
    {
        Http::fake(['*' => Http::response($this->tokenResponse('shpat_renewed', 'shprt_2'))]);
        $this->quietStore('+50 days');
        $this->quietStore('+80 days', 'recent.myshopify.com');
        $this->quietStore('-1 day', 'expired.myshopify.com');
        $this->store(['shop' => 'old.myshopify.com']);

        $this->artisan('shopify:renew-expiring-tokens')->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertSame('shprt_2', $this->row()->refresh_token);
        $this->assertGreaterThan(strtotime('+89 days'), strtotime($this->row()->refresh_token_expires_at));
        $this->assertSame('shpat_old', DB::table('user_stores')->where('shop', 'old.myshopify.com')->value('token'));
    }

    public function test_daily_renewal_failure_keeps_the_tokens_and_carries_on(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 401),
            '*'             => Http::response($this->tokenResponse('shpat_renewed', 'shprt_2')),
        ]);
        $this->quietStore('+10 days');
        $this->quietStore('+20 days', 'second.myshopify.com');

        $this->artisan('shopify:renew-expiring-tokens')->assertExitCode(0);

        $this->assertSame('shprt_1', $this->row()->refresh_token);
        $this->assertSame('shprt_2', DB::table('user_stores')->where('shop', 'second.myshopify.com')->value('refresh_token'));
    }

    public function test_daily_renewal_is_scheduled(): void
    {
        $commands = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->pluck('command')->implode(' ');
        $this->assertStringContainsString('shopify:renew-expiring-tokens', $commands);
    }

    public function test_dead_token_asks_for_approval_once_not_in_a_loop(): void
    {
        $this->fakeShopify(401, Http::response(['error' => 'invalid_grant'], 401));
        $this->quietStore('-1 day');
        $this->assertTrue(ShopifyToken::needsApproval(self::SHOP));
        $this->assertFalse(ShopifyToken::needsApproval(self::SHOP));
        $this->assertStringContainsString('state=renew-token', ShopifyToken::approvalUrl(self::SHOP));
    }

    public function test_dead_old_token_also_asks_for_approval(): void
    {
        $this->fakeShopify(401, Http::response([], 500));
        $this->store();
        $this->assertTrue(ShopifyToken::needsApproval(self::SHOP));
    }

    public function test_working_token_or_other_shopify_errors_never_ask_for_approval(): void
    {
        $this->store();
        foreach ([200, 402, 403, 404, 429, 500, 503] as $status) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            $this->fakeShopify($status, Http::response(['error' => 'invalid_grant'], 401));
            $this->assertFalse(ShopifyToken::needsApproval(self::SHOP), "status $status");
        }
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        });
        $this->assertFalse(ShopifyToken::needsApproval(self::SHOP), 'timeout');
    }

    public function test_no_approval_when_the_refresh_works_or_fails_only_temporarily(): void
    {
        $this->quietStore('+50 days');
        $this->fakeShopify(401, Http::response([], 503));
        $this->assertFalse(ShopifyToken::needsApproval(self::SHOP));
        $this->assertSame('shprt_1', $this->row()->refresh_token);

        Http::swap(new \Illuminate\Http\Client\Factory());
        $this->fakeShopify(401, Http::response($this->tokenResponse('shpat_renewed', 'shprt_2')));
        $this->assertFalse(ShopifyToken::needsApproval(self::SHOP));
        $this->assertSame('shpat_renewed', $this->row()->token);
    }
}
