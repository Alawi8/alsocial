<?php

namespace App\Services\OAuth;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal LinkedIn "3-legged" OAuth client built on the OpenID Connect
 * endpoints. Socialite's bundled LinkedIn driver still targets the retired
 * v2 /me API and the deprecated r_liteprofile scope, so it cannot be used with
 * applications created today.
 */
class LinkedInOAuthClient
{
    public function configured(): bool
    {
        return filled(config('services.linkedin.client_id'))
            && filled(config('services.linkedin.client_secret'));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public function authorizationUrl(array $scopes, string $state, string $redirectUri): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => implode(' ', $scopes),
        ]);
    }

    /**
     * @return array{access_token: string, expires_in: int|null, refresh_token: string|null, scope: string|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->timeout(30)->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => config('services.linkedin.client_id'),
            'client_secret' => config('services.linkedin.client_secret'),
        ]);

        if (! $response->successful() || blank($response->json('access_token'))) {
            $message = $response->json('error_description')
                ?: $response->json('error')
                ?: 'LinkedIn token exchange failed (HTTP '.$response->status().').';

            throw new RuntimeException((string) $message);
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_in' => $response->json('expires_in'),
            'refresh_token' => $response->json('refresh_token'),
            'scope' => $response->json('scope'),
        ];
    }

    /**
     * @return array{sub: string, name?: string, given_name?: string, family_name?: string, picture?: string, email?: string}
     */
    public function userInfo(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(30)
            ->get('https://api.linkedin.com/v2/userinfo');

        if (! $response->successful() || blank($response->json('sub'))) {
            throw new RuntimeException(
                (string) ($response->json('message') ?: 'LinkedIn userinfo request failed (HTTP '.$response->status().').'),
            );
        }

        return (array) $response->json();
    }
}
