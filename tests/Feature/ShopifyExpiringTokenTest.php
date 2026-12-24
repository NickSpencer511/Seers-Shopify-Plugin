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
}
