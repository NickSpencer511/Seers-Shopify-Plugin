<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shopify expiring offline access tokens (required by Jan 1, 2027).
 * `token` keeps the current access token; these columns hold the refresh token and both expiry times.
 * Empty refresh_token = the store still has an old non-expiring token (App\Support\ShopifyToken leaves it as is).
 */
class AddExpiringTokenFieldsToUserStoresTable extends Migration
{
    public function up()
    {
        Schema::table('user_stores', function (Blueprint $table) {
            if (!Schema::hasColumn('user_stores', 'refresh_token')) {
                $table->text('refresh_token')->nullable();
            }
            if (!Schema::hasColumn('user_stores', 'token_expires_at')) {
                $table->dateTime('token_expires_at')->nullable();
            }
            if (!Schema::hasColumn('user_stores', 'refresh_token_expires_at')) {
                $table->dateTime('refresh_token_expires_at')->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('user_stores', function (Blueprint $table) {
            $table->dropColumn(['refresh_token', 'token_expires_at', 'refresh_token_expires_at']);
        });
    }
}
