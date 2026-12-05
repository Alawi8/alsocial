<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Meta Threads OAuth (threads.net) + long-lived token exchange.
 */
class ThreadsOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.threads.client_id'))
            && filled(config('services.threads.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://threads.net/oauth/authorize?'.http_build_query([
            'client_id' => config('services.threads.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, user_id: string}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->timeout(30)->post('https://graph.threads.net/oauth/access_token', [
            'client_id' => config('services.threads.client_id'),
            'client_secret' => config('services.threads.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_message') ?: 'Threads token exchange failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'user_id' => (string) $response->json('user_id'),
        ];
    }

    /**
     * Exchange the short-lived token for the 60-day token.
     *
     * @return array{access_token: string, expires_in: int|null}
     */
    public function longLivedToken(string $shortLivedToken): array
    {
        $response = Http::timeout(30)->get('https://graph.threads.net/access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => config('services.threads.client_secret'),
            'access_token' => $shortLivedToken,
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_message') ?: 'Threads long-lived token exchange failed.'),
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
        $response = Http::timeout(30)->get('https://graph.threads.net/v1.0/me', [
            'fields' => 'id,username,threads_profile_picture_url',
            'access_token' => $accessToken,
        ]);

        if (! $response->successful() || blank($response->json('id'))) {
            throw new RuntimeException(
                (string) ($response->json('error.message') ?: 'Threads profile request failed.'),
            );
        }

        return [
            'id' => (string) $response->json('id'),
            'username' => $response->json('username'),
            'avatar' => $response->json('threads_profile_picture_url'),
        ];
    }
}
