<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Shopify expiring offline access tokens (Shopify requirement, Jan 1, 2027).
 * https://shopify.dev/docs/apps/build/authentication-authorization/migrate-to-expiring-offline-access-tokens
 *
 * - Install / re-auth asks for an expiring token (expiring=1); tokenFields() turns Shopify's answer into the
 *   user_stores columns (token, refresh_token, token_expires_at, refresh_token_expires_at).
 * - valid() is called before every Admin API request: it renews the token shortly before it expires
 *   (refresh tokens rotate, so the new pair is saved at once) and returns the token to use.
 * - Stores with no refresh_token still have an old non-expiring token: valid() returns it unchanged, so nothing
 *   changes for them until `php artisan shopify:migrate-expiring-tokens --run` converts them (migrate()).
 * - A refresh token lasts 90 days and every renewal starts a new 90 days. `shopify:renew-expiring-tokens` (daily)
 *   renews stores nobody has used for a while, so they never reach the end of it.
 * - needsApproval(): the saved token is really dead when the merchant opens the app, so UserController sends them
 *   through Shopify's approval page once (approvalUrl()). No reinstall; the store's settings are kept.
 * Tokens are never logged.
 */
class ShopifyToken
{
    /** Renew this many seconds before the access token expires. */
    private const RENEW_BEFORE = 300;

    /** OAuth "state" of a token-only approval: the callback saves the token and leaves the store's settings alone. */
    public const APPROVAL_STATE = 'renew-token';

    /** After sending a merchant to the approval page, do not send that store again for this many seconds (no loops). */
    private const APPROVAL_PAUSE = 120;

    public static function table(): string
    {
        return (string) (config('app.table_user_stores') ?: 'user_stores');
    }

    /** Only real Shopify store domains (the token endpoint is called on this host). */
    public static function validShop(string $shop): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/i', $shop);
    }

    /** Shopify's token response -> user_stores columns. */
    public static function tokenFields(array $body): array
    {
        $now = time();
        return [
            'token'                    => (string) ($body['access_token'] ?? ''),
            'refresh_token'            => isset($body['refresh_token']) ? (string) $body['refresh_token'] : null,
            'token_expires_at'         => isset($body['expires_in']) ? date('Y-m-d H:i:s', $now + (int) $body['expires_in']) : null,
            'refresh_token_expires_at' => isset($body['refresh_token_expires_in']) ? date('Y-m-d H:i:s', $now + (int) $body['refresh_token_expires_in']) : null,
        ];
    }

    /** Save a token response (install / re-auth / refresh / migration) on the store row. */
    public static function save(string $shop, array $body): bool
    {
        $fields = self::tokenFields($body);
        if ($fields['token'] === '') {
            return false;
        }
        try {
            return DB::table(self::table())->where('shop', $shop)->update($fields) > 0;
        } catch (\Throwable $e) {
            // e.g. the new columns are not migrated yet: never break install / re-auth over this.
            Log::error('Shopify token fields not saved', ['shop' => $shop, 'error' => get_class($e)]);
            return false;
        }
    }

    /**
     * The token to send to the Admin API for this store. Old non-expiring tokens are returned unchanged;
     * expiring ones are renewed when they are about to expire.
     */
    public static function valid(string $shop, string $token): string
    {
        if ($shop === '' || $token === '') {
            return $token;
        }
        try {
            $row = self::row($shop);
        } catch (\Throwable $e) {
            return $token;
        }
        if (!$row || empty($row->refresh_token)) {
            return $token; // not migrated yet: behaves exactly as before
        }
        if (!hash_equals((string) $row->token, $token)) {
            // The caller holds a different token than the saved one (e.g. a brand-new token during install,
            // before it is saved): use it as given.
            return $token;
        }
        if (!self::expiresSoon($row)) {
            return $token;
        }
        return self::refresh($shop) ?? $token;
    }

    /**
     * Renew the token with the refresh token. One renewal per store at a time. Returns the new token or null.
     * $force renews even when the access token is not about to expire (to start a new 90 days).
     * $dead is set to true only when Shopify says the refresh token itself is no longer accepted.
     */
    public static function refresh(string $shop, bool $force = false, ?bool &$dead = null): ?string
    {
        $dead = false;
        if (!self::validShop($shop)) {
            return null;
        }

        $lock = null;
        try {
            $lock = Cache::lock('shopify-token-refresh:' . strtolower($shop), 30);
            $lock->block(15);
        } catch (LockTimeoutException $e) {
            // Another request is renewing right now: use what it saved.
            $row = self::row($shop);
            return ($row && !self::expiresSoon($row)) ? (string) $row->token : null;
        } catch (\Throwable $e) {
            $lock = null; // cache without locks: carry on without one
        }

        try {
            $row = self::row($shop);
            if (!$row || empty($row->refresh_token)) {
                return null;
            }
            if (!$force && !self::expiresSoon($row)) {
                return (string) $row->token; // renewed by another request while we waited
            }

            $response = self::post($shop, [
                'client_id'     => config('app.shopify_apikey'),
                'client_secret' => config('app.shopify_secret'),
                'grant_type'    => 'refresh_token',
                'refresh_token' => $row->refresh_token,
            ]);
            if (!$response || !$response->successful() || empty($response->json('access_token'))) {
                $dead = $response && $response->status() === 401 && $response->json('error') === 'invalid_grant';
                Log::error('Shopify token refresh failed', [
                    'shop'   => $shop,
                    'status' => $response ? $response->status() : null,
                    'error'  => $response ? $response->json('error') : 'no response',
                ]);
                return null;
            }

            $body = $response->json();
            if (!self::save($shop, $body)) {
                Log::critical('Shopify token refreshed but could not be saved', ['shop' => $shop]);
            } else {
                Log::info('Shopify token refreshed', ['shop' => $shop]);
            }
            return (string) $body['access_token'];
        } finally {
            if ($lock) {
                try {
                    $lock->release();
                } catch (\Throwable $e) {
                }
            }
        }
    }

    /**
     * Convert a store's old non-expiring token to an expiring one (token exchange, no reinstall).
     * Shopify retires the old token at once, so the new pair is saved straight away.
     * Returns 'migrated', 'skipped' (nothing to do) or 'failed'.
     */
    public static function migrate(string $shop): string
    {
        if (!self::validShop($shop)) {
            return 'skipped';
        }
        $row = self::row($shop);
        if (!$row || empty($row->token) || !empty($row->refresh_token)) {
            return 'skipped';
        }

        $response = self::post($shop, [
            'grant_type'           => 'urn:ietf:params:oauth:grant-type:token-exchange',
            'client_id'            => config('app.shopify_apikey'),
            'client_secret'        => config('app.shopify_secret'),
            'subject_token'        => $row->token,
            'subject_token_type'   => 'urn:shopify:params:oauth:token-type:offline-access-token',
            'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token',
            'expiring'             => '1',
        ]);
        if (!$response || !$response->successful() || empty($response->json('access_token'))) {
            Log::warning('Shopify token migration failed', [
                'shop'   => $shop,
                'status' => $response ? $response->status() : null,
                'error'  => $response ? $response->json('error') : 'no response',
            ]);
            return 'failed';
        }

        if (!self::save($shop, $response->json())) {
            // Shopify returns the same new pair if the same request is sent again within 7 days.
            Log::critical('Shopify token migrated but not saved: run the migration again for this shop within 7 days', ['shop' => $shop]);
            return 'failed';
        }
        Log::info('Shopify token migrated to expiring', ['shop' => $shop]);
        return 'migrated';
    }

    /**
     * True when the store's saved token is really dead and only the merchant's approval can replace it:
     * Shopify answers 401 to the token AND (for expiring tokens) refuses the refresh token too.
     * A timeout, a Shopify outage, a missing permission or a frozen store is never treated as dead.
     */
    public static function needsApproval(string $shop): bool
    {
        if (!self::validShop($shop)) {
            return false;
        }
        try {
            $row = self::row($shop);
            if (!$row || empty($row->token) || self::adminStatus($shop, (string) $row->token) !== 401) {
                return false;
            }
            if (!empty($row->refresh_token)) {
                self::refresh($shop, true, $dead);
                if (!$dead) {
                    return false; // renewed now, or a temporary problem
                }
            }
            if (!Cache::add('shopify-approval:' . strtolower($shop), 1, self::APPROVAL_PAUSE)) {
                return false; // just sent there: show the page as before instead of looping
            }
        } catch (\Throwable $e) {
            return false;
        }
        Log::warning('Shopify token is dead: asking the merchant to approve again', ['shop' => $shop]);
        return true;
    }

    /** Shopify's approval page for a token-only renewal. */
    public static function approvalUrl(string $shop): string
    {
        return 'https://' . $shop . '/admin/oauth/authorize?client_id=' . config('app.shopify_apikey')
            . '&scope=' . urlencode((string) config('app.shopify_scope'))
            . '&redirect_uri=' . urlencode(rtrim((string) config('app.url'), '/'))
            . '&state=' . self::APPROVAL_STATE;
    }

    /** HTTP status Shopify gives this token, or null when there was no answer. */
    private static function adminStatus(string $shop, string $token): ?int
    {
        $day = strtotime('-1 day');
        $version = date('Y', $day) . '-' . ['01', '04', '07', '10'][intdiv((int) date('n', $day) - 1, 3)];
        try {
            return Http::withHeaders(['X-Shopify-Access-Token' => $token])->acceptJson()->timeout(10)
                ->get('https://' . $shop . '/admin/api/' . $version . '/shop.json')->status();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function row(string $shop): ?object
    {
        return DB::table(self::table())->where('shop', $shop)
            ->first(['shop', 'token', 'refresh_token', 'token_expires_at', 'refresh_token_expires_at']);
    }

    private static function expiresSoon(object $row): bool
    {
        if (empty($row->token_expires_at)) {
            return false;
        }
        $at = strtotime((string) $row->token_expires_at);
        return $at === false || $at <= time() + self::RENEW_BEFORE;
    }

    /** POST to the store's token endpoint; retries network errors, 429 and 5xx (Shopify's advice). */
    private static function post(string $shop, array $form)
    {
        try {
            return Http::asForm()->acceptJson()->timeout(20)
                ->retry(3, 500, function ($e) {
                    if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
                        return true;
                    }
                    $status = ($e instanceof \Illuminate\Http\Client\RequestException) ? $e->response->status() : 0;
                    return $status === 429 || $status >= 500;
                }, false)
                ->post('https://' . $shop . '/admin/oauth/access_token', $form);
        } catch (\Throwable $e) {
            Log::error('Shopify token request error', ['shop' => $shop, 'error' => get_class($e)]);
            return null;
        }
    }
}
