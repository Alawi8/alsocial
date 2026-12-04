<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google / YouTube OAuth 2.0 client (installed-app style web flow) and the
 * channel lookup used when connecting an account.
 */
class YouTubeOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.youtube.client_id'))
            && filled(config('services.youtube.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.youtube.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, expires_in: int|null, scope: string|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_description') ?: $response->json('error') ?: 'Google token exchange failed.'),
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
     * @return array{access_token: string, expires_in: int|null}
     */
    public function refresh(string $refreshToken): array
    {
        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new RuntimeException(
                (string) ($response->json('error_description') ?: 'Google token refresh failed.'),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_in' => $response->json('expires_in'),
        ];
    }

    /**
     * @return array{id: string, title: string, thumb: string|null, uploads_playlist: string|null}
     */
    public function channel(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(30)
            ->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'snippet,contentDetails',
                'mine' => 'true',
            ]);

        $item = $response->json('items.0');

        if (! $response->successful() || blank($item['id'] ?? null)) {
            throw new RuntimeException(
                (string) (data_get($response->json(), 'error.message') ?: 'No YouTube channel found for this Google account.'),
            );
        }

        return [
            'id' => (string) $item['id'],
            'title' => (string) ($item['snippet']['title'] ?? 'YouTube Channel'),
            'thumb' => $item['snippet']['thumbnails']['default']['url'] ?? null,
            'uploads_playlist' => $item['contentDetails']['relatedPlaylists']['uploads'] ?? null,
        ];
    }
}
