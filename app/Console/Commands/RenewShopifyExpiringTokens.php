<?php

namespace App\Console\Commands;

use App\Support\ShopifyToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the tokens of quiet stores alive. A Shopify refresh token lasts 90 days and each renewal starts a new
 * 90 days; stores in use renew by themselves, this does it for the ones nobody has opened for about a month.
 * Runs daily (App\Console\Kernel), so a store that fails is tried again every day for about two months.
 *
 * Stores that still have an old non-expiring token (no refresh token) are never touched.
 */
class RenewShopifyExpiringTokens extends Command
{
    /** Renew when fewer than this many days are left of the 90. */
    private const DAYS_LEFT = 60;

    /** Stop starting new renewals after this many seconds; the rest are done the next day. */
    private const MAX_SECONDS = 240;

    protected $signature = 'shopify:renew-expiring-tokens';

    protected $description = 'Renew Shopify tokens of stores that have not been used for a while';

    public function handle(): int
    {
        try {
            $shops = DB::table(ShopifyToken::table())
                ->whereNotNull('refresh_token')->where('refresh_token', '!=', '')
                ->whereBetween('refresh_token_expires_at', [
                    date('Y-m-d H:i:s'),
                    date('Y-m-d H:i:s', strtotime('+' . self::DAYS_LEFT . ' days')),
                ])
                ->orderBy('refresh_token_expires_at')->pluck('shop')->all();
        } catch (\Throwable $e) {
            Log::error('Shopify token renewal could not read the stores', ['error' => get_class($e)]);
            $this->error('Could not read the stores (are the new columns migrated?).');
            return self::FAILURE;
        }

        $start = time();
        $renewed = $failed = 0;
        foreach ($shops as $shop) {
            if (time() - $start >= self::MAX_SECONDS) {
                break;
            }
            ShopifyToken::refresh((string) $shop, true) !== null ? $renewed++ : $failed++;
            usleep(200000); // gentle on Shopify's rate limits
        }

        $result = ['due' => count($shops), 'renewed' => $renewed, 'failed' => $failed];
        Log::info('Shopify token renewal finished', $result);
        $this->info("Due {$result['due']}, renewed {$renewed}, failed {$failed}.");
        return self::SUCCESS;
    }
}
