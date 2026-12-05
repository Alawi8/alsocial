<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pinterest API v5 OAuth client.
 */
class PinterestOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.pinterest.client_id'))
            && filled(config('services.pinterest.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://www.pinterest.com/oauth/?'.http_build_query([
            'client_id' => config('services.pinterest.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, expires_in: int|null, scope: string|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::withBasicAuth(
            (string) config('services.pinterest.client_id'),
            (string) config('services.pinterest.client_secret'),
        )->asForm()->timeout(30)->post('https://api.pinterest.com/v5/oauth/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('message') ?: 'Pinterest token exchange failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in' => $response->json('expires_in'),
            'scope' => $response->json('scope'),
        ];
    }

    /**
     * @return array{access_token: string, expires_in: int|null, refresh_token: string|null}
     */
    public function refresh(string $refreshToken): array
    {
        $response = Http::withBasicAuth(
            (string) config('services.pinterest.client_id'),
            (string) config('services.pinterest.client_secret'),
        )->asForm()->timeout(30)->post('https://api.pinterest.com/v5/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('message') ?: 'Pinterest token refresh failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_in' => $response->json('expires_in'),
            'refresh_token' => $response->json('refresh_token'),
        ];
    }

    /**
     * @return array{username: string|null, avatar: string|null}
     */
    public function user(string $accessToken): array
    {
        $response = Http::withToken($accessToken)->timeout(30)->get('https://api.pinterest.com/v5/user_account');

        if (! $response->successful()) {
            throw new RuntimeException(
                (string) ($response->json('message') ?: 'Pinterest user request failed.'),
            );
        }

        return [
            'username' => $response->json('username'),
            'avatar' => $response->json('profile_image'),
        ];
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function boards(string $accessToken): array
    {
        $response = Http::withToken($accessToken)->timeout(30)->get('https://api.pinterest.com/v5/boards', [
            'page_size' => 100,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                (string) ($response->json('message') ?: 'Pinterest boards request failed.'),
            );
        }

        return collect($response->json('items', []))->map(fn (array $board) => [
            'id' => (string) $board['id'],
            'name' => (string) ($board['name'] ?? 'Board'),
        ])->all();
    }
}
