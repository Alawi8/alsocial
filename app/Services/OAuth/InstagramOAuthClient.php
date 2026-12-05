<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Instagram Login flow (Instagram API with Instagram Login), using the
 * Instagram App ID / App Secret rather than a Facebook Page token.
 */
class InstagramOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.instagram.client_id'))
            && filled(config('services.instagram.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://www.instagram.com/oauth/authorize?'.http_build_query([
            'client_id' => config('services.instagram.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, user_id: string|null, permissions: array<int, string>|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->timeout(30)->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => config('services.instagram.client_id'),
            'client_secret' => config('services.instagram.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_message') ?: $response->json('error') ?: 'Instagram token exchange failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'user_id' => $response->json('user_id'),
            'permissions' => $response->json('permissions'),
        ];
    }

    /**
     * Exchange the short-lived token for the 60-day token.
     *
     * @return array{access_token: string, expires_in: int|null}
     */
    public function longLivedToken(string $shortLivedToken): array
    {
        $response = Http::timeout(30)->get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => config('services.instagram.client_secret'),
            'access_token' => $shortLivedToken,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_message') ?: 'Instagram long-lived token exchange failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_in' => $response->json('expires_in'),
        ];
    }

    /**
     * @return array{id: string, username: string|null, avatar: string|null}
     */
    public function profile(string $accessToken): array
    {
        $base = rtrim((string) config('services.instagram.graph_base', 'https://graph.instagram.com'), '/');
        $version = (string) config('services.instagram.api_version', 'v23.0');

        $response = Http::timeout(30)->get($base.'/'.$version.'/me', [
            'fields' => 'user_id,username,profile_picture_url',
            'access_token' => $accessToken,
        ]);

        if (! $response->successful() || blank($response->json('user_id'))) {
            throw new RuntimeException(
                (string) (data_get($response->json(), 'error.message') ?: 'Instagram profile request failed.'),
            );
        }

        return [
            'id' => (string) $response->json('user_id'),
            'username' => $response->json('username'),
            'avatar' => $response->json('profile_picture_url'),
        ];
    }
}
