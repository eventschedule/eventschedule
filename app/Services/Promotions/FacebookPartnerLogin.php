<?php

namespace App\Services\Promotions;

use Illuminate\Support\Facades\Http;

/** Facebook Login for Business: the address a partner approves on, and what its answer is worth. */
class FacebookPartnerLogin
{
    public static function address(string $configId, string $redirectUri, string $state): string
    {
        return 'https://www.facebook.com/'.self::version().'/dialog/oauth?'.http_build_query([
            'client_id' => config('services.meta.app_id'),
            'redirect_uri' => $redirectUri,
            'config_id' => $configId,
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'state' => $state,
        ]);
    }

    /** Null when Facebook gave no token, or did not say whose it is. */
    public static function exchange(string $code, string $redirectUri): ?PartnerLogin
    {
        try {
            $response = Http::timeout(30)->get('https://graph.facebook.com/'.self::version().'/oauth/access_token', [
                'client_id' => config('services.meta.app_id'),
                'client_secret' => config('services.meta.app_secret'),
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! $token) {
                return null;
            }

            $assets = (new MetaAdsService($token, '', ''))->listOwnAssets();
            $metaUserId = (string) Http::timeout(30)->get('https://graph.facebook.com/'.self::version().'/me', ['access_token' => $token, 'fields' => 'id'])->json('id');
        } catch (\Throwable $e) {
            // A transfer failure's message ends with the address asked, which carries the app
            // secret, the code or the token in its query string, and not only for the five cURL
            // errors Laravel turns into a ConnectionException: never reported as it is.
            report(new \RuntimeException('Boost partner login failed: '.class_basename($e).': '.self::withoutQueries($e->getMessage())));

            return null;
        }

        // Who the token belongs to is what Meta's deauthorize and data-deletion callbacks name
        // (ForgetMetaUser): a token stored without it, or under the id of the person who logged in
        // before, would outlive its owner's withdrawal or be wiped by somebody else's.
        if ($metaUserId === '') {
            return null;
        }

        return new PartnerLogin(
            token: $token,
            metaUserId: $metaUserId,
            expiresAt: $response->json('expires_in') ? now()->addSeconds((int) $response->json('expires_in')) : null,
            pages: collect($assets['pages'])->map(fn ($p) => ['id' => (string) $p['id'], 'name' => (string) ($p['name'] ?? $p['id'])])->values()->all(),
            adAccounts: collect($assets['ad_accounts'])->map(fn ($a) => ['id' => MetaAdsService::bareAccountId((string) $a['id']), 'name' => (string) ($a['name'] ?? $a['id']), 'currency' => $a['currency'] ?? null])->values()->all(),
        );
    }

    private static function version(): string
    {
        return (string) config('services.meta.api_version', 'v21.0');
    }

    /** A message with every address's query string taken out. */
    private static function withoutQueries(string $message): string
    {
        return (string) preg_replace('~(\bhttps?://[^\s?#]+)\?\S*~i', '$1?[query removed]', $message);
    }
}
