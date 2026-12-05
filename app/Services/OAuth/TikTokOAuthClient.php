<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok Login Kit + user info.
 */
class TikTokOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.tiktok.client_key'))
            && filled(config('services.tiktok.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/?'.http_build_query([
            'client_key' => config('services.tiktok.client_key'),
            'scope' => implode(',', $scopes),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, expires_in: int|null, open_id: string|null, scope: string|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->timeout(30)->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => config('services.tiktok.client_key'),
            'client_secret' => config('services.tiktok.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_description') ?: $response->json('error') ?: 'TikTok token exchange failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in' => $response->json('expires_in'),
            'open_id' => $response->json('open_id'),
            'scope' => $response->json('scope'),
        ];
    }

    /**
     * @return array{open_id: string, display_name: string|null, avatar: string|null}
     */
    public function profile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(30)
            ->get('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => 'open_id,display_name,avatar_url,username',
            ]);

        $user = $response->json('data.user');

        if (! $response->successful() || blank($user['open_id'] ?? null)) {
            throw new RuntimeException(
                (string) (data_get($response->json(), 'error.message') ?: 'TikTok profile request failed.'),
            );
        }

        return [
            'open_id' => (string) $user['open_id'],
            'display_name' => $user['display_name'] ?? $user['username'] ?? null,
            'avatar' => $user['avatar_url'] ?? null,
        ];
    }
}
