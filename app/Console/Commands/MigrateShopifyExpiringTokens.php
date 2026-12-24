<?php

namespace App\Console\Commands;

use App\Support\ShopifyToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time conversion of stores' old non-expiring offline tokens to expiring ones (Shopify, Jan 1 2027),
 * without the merchant reinstalling. Shopify retires each old token as soon as it is converted.
 *
 *   php artisan shopify:migrate-expiring-tokens                 lists what would be converted (changes nothing)
 *   php artisan shopify:migrate-expiring-tokens --shop=x.myshopify.com --run   one store (try this first)
 *   php artisan shopify:migrate-expiring-tokens --run           all remaining stores, one at a time
 *
 * Safe to run again: stores that already have a refresh token are skipped.
 */
class MigrateShopifyExpiringTokens extends Command
{
    protected $signature = 'shopify:migrate-expiring-tokens {--shop= : Only this store (x.myshopify.com)} {--run : Actually convert (without it, nothing changes)}';

    protected $description = 'Convert stored non-expiring Shopify offline tokens to expiring ones (no reinstall)';

    public function handle(): int
    {
        $query = DB::table(ShopifyToken::table())
            ->whereNotNull('token')->where('token', '!=', '')
            ->where(function ($q) {
                $q->whereNull('refresh_token')->orWhere('refresh_token', '=', '');
            });
        if ($this->option('shop')) {
            $query->where('shop', (string) $this->option('shop'));
        }
        $shops = $query->orderBy('shop')->pluck('shop')->all();

        $this->info(count($shops) . ' store(s) still have a non-expiring token.');
        if (!$this->option('run')) {
            foreach ($shops as $shop) {
                $this->line('  ' . $shop);
            }
            $this->comment('Nothing changed. Add --run to convert (try one store first with --shop=...).');
            return self::SUCCESS;
        }

        $counts = ['migrated' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($shops as $shop) {
            $result = ShopifyToken::migrate((string) $shop);
            $counts[$result]++;
            $this->line(str_pad($result, 9) . ' ' . $shop);
            usleep(300000); // gentle on Shopify's rate limits
        }
        $this->info("Migrated {$counts['migrated']}, skipped {$counts['skipped']}, failed {$counts['failed']}.");
        if ($counts['failed'] > 0) {
            $this->warn('Failed stores keep their old token (still working) and are logged; uninstalled stores fail here too. Re-run later to retry.');
        }
        return self::SUCCESS;
    }
}
