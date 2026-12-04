<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\OAuth\LinkedInOAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    public function __construct(private readonly LinkedInOAuthClient $linkedin) {}

    /**
     * Send the user to the platform OAuth screen.
     */
    public function redirect(string $provider): RedirectResponse
    {
        $enum = $this->resolveProvider($provider);

        if (! $this->hasCredentials($enum)) {
            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.credentials_missing', ['platform' => $enum->shortName()]));
        }

        if ($enum->driver() === 'linkedin') {
            $state = Str::random(40);
            $redirectUri = route('social.callback', $enum->value);

            session([
                'linkedin_oauth_state' => $state,
                'linkedin_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->linkedin->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        // Facebook keeps using Socialite. setScopes() replaces Socialite's
        // default "email" scope, which is not needed and may be unavailable.
        return Socialite::driver('facebook')
            ->setScopes($this->scopes($enum))
            ->fields(['name', 'picture.width(1920)'])
            ->redirect();
    }

    /**
     * Handle the OAuth callback and persist the connected account(s).
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        $enum = $this->resolveProvider($provider);

        try {
            $accounts = $enum->driver() === 'linkedin'
                ? $this->handleLinkedInCallback($enum, $request)
                : $this->handleFacebookCallback($enum);
        } catch (\Throwable $e) {
            Log::warning('OAuth callback failed', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);

            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.connect_failed', ['message' => $e->getMessage()]));
        }

        if ($accounts === []) {
            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.no_pages_found'));
        }

        return redirect()
            ->route('accounts.index')
            ->with('status', __('accounts.connect_success', ['count' => count($accounts)]));
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handleFacebookCallback(SocialProvider $enum): array
    {
        $remote = Socialite::driver('facebook')
            ->fields(['name', 'picture.width(1920)'])
            ->user();

        /** @var User $user */
        $user = request()->user();

        return $this->connectFacebook($user, $remote);
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handleLinkedInCallback(SocialProvider $enum, Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('linkedin_oauth_state');
        $redirectUri = $request->session()->pull('linkedin_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $token = $this->linkedin->exchangeCode((string) $request->query('code'), $redirectUri);
        $profile = $this->linkedin->userInfo($token['access_token']);

        /** @var User $user */
        $user = $request->user();

        if ($enum === SocialProvider::LinkedInPersonal) {
            return [$this->connectLinkedInProfile($user, $profile, $token)];
        }

        return $this->connectLinkedInCompanies($user, $profile, $token);
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function connectFacebook(User $user, $remote): array
    {
        $response = Http::timeout(30)->get(
            'https://graph.facebook.com/'.config('services.facebook.graph_version', 'v21.0').'/me/accounts',
            [
                'access_token' => $remote->token,
                'fields' => 'id,name,access_token,picture',
            ],
        );

        if (! $response->successful()) {
            throw new \RuntimeException(
                data_get($response->json(), 'error.message', 'Facebook Graph API error '.$response->status()),
            );
        }

        $pages = $response->json('data', []);
        $created = [];

        foreach ($pages as $page) {
            $account = SocialAccount::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'provider' => SocialProvider::Facebook,
                    'provider_account_id' => (string) $page['id'],
                ],
                [
                    'name' => $page['name'] ?? 'Facebook Page',
                    'username' => null,
                    'avatar_url' => $page['picture']['data']['url'] ?? null,
                    'account_type' => 'page',
                    'status' => 'connected',
                    'token_expires_at' => null,
                    'meta' => ['connected_via' => 'oauth'],
                ],
            );

            // Page tokens obtained from /me/accounts are long-lived and do not expire.
            $account->token()->create([
                'access_token' => $page['access_token'] ?? $remote->token,
                'refresh_token' => null,
                'token_type' => 'Bearer',
                'scopes' => ['pages_manage_posts', 'pages_read_engagement'],
                'expires_at' => null,
                'refreshed_at' => now(),
            ]);

            $created[] = $account;
        }

        return $created;
    }

    /**
     * @param  array{sub: string, name?: string, picture?: string}  $profile
     * @param  array{access_token: string, expires_in?: int|null, refresh_token?: string|null}  $token
     */
    private function connectLinkedInProfile(User $user, array $profile, array $token): SocialAccount
    {
        $expiresAt = now()->addSeconds((int) ($token['expires_in'] ?? 5184000));

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::LinkedInPersonal,
                'provider_account_id' => (string) $profile['sub'],
            ],
            [
                'name' => $profile['name'] ?? 'LinkedIn Profile',
                'username' => null,
                'avatar_url' => $profile['picture'] ?? null,
                'account_type' => 'profile',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => ['connected_via' => 'oauth'],
            ],
        );

        $account->token()->create([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? null,
            'token_type' => 'Bearer',
            'scopes' => ['openid', 'profile', 'w_member_social'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return $account;
    }

    /**
     * @param  array{sub: string, name?: string}  $profile
     * @param  array{access_token: string, expires_in?: int|null, refresh_token?: string|null}  $token
     * @return array<int, SocialAccount>
     */
    private function connectLinkedInCompanies(User $user, array $profile, array $token): array
    {
        $headers = [
            'Authorization' => 'Bearer '.$token['access_token'],
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => (string) config('services.linkedin.api_version', '202411'),
        ];

        $response = Http::withHeaders($headers)
            ->timeout(30)
            ->get('https://api.linkedin.com/rest/organizationAcls', [
                'q' => 'roleAssignee',
                'role' => 'ADMINISTRATOR',
                'state' => 'APPROVED',
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException(
                data_get($response->json(), 'message', 'LinkedIn organization access error '.$response->status()),
            );
        }

        $elements = $response->json('elements', []);
        $created = [];
        $expiresAt = now()->addSeconds((int) ($token['expires_in'] ?? 5184000));

        foreach ($elements as $element) {
            $urn = (string) ($element['organization'] ?? '');

            if (! str_starts_with($urn, 'urn:li:organization:')) {
                continue;
            }

            $organizationId = substr($urn, strlen('urn:li:organization:'));
            $name = $this->linkedInOrganizationName($organizationId, $headers)
                ?? 'LinkedIn Company '.$organizationId;

            $account = SocialAccount::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'provider' => SocialProvider::LinkedInCompany,
                    'provider_account_id' => $organizationId,
                ],
                [
                    'name' => $name,
                    'username' => null,
                    'avatar_url' => null,
                    'account_type' => 'organization',
                    'status' => 'connected',
                    'token_expires_at' => $expiresAt,
                    'meta' => ['connected_via' => 'oauth'],
                ],
            );

            $account->token()->create([
                'access_token' => $token['access_token'],
                'refresh_token' => $token['refresh_token'] ?? null,
                'token_type' => 'Bearer',
                'scopes' => ['w_organization_social', 'r_organization_social'],
                'expires_at' => $expiresAt,
                'refreshed_at' => now(),
            ]);

            $created[] = $account;
        }

        return $created;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function linkedInOrganizationName(string $organizationId, array $headers): ?string
    {
        $response = Http::withHeaders($headers)
            ->timeout(20)
            ->get('https://api.linkedin.com/rest/organizations/'.$organizationId);

        if (! $response->successful()) {
            return null;
        }

        return $response->json('localizedName') ?: null;
    }

    private function resolveProvider(string $provider): SocialProvider
    {
        $enum = SocialProvider::tryFrom($provider);

        abort_if($enum === null, 404);

        return $enum;
    }

    private function hasCredentials(SocialProvider $provider): bool
    {
        if ($provider->driver() === 'linkedin') {
            return $this->linkedin->configured();
        }

        $driver = $provider->driver();

        return filled(config("services.{$driver}.client_id"))
            && filled(config("services.{$driver}.client_secret"));
    }

    /**
     * @return array<int, string>
     */
    private function scopes(SocialProvider $provider): array
    {
        $facebook = (array) config('services.facebook.scopes', [
            'pages_show_list',
            'pages_read_engagement',
            'pages_manage_posts',
            'read_insights',
        ]);

        $linkedin = (array) config('services.linkedin.scopes', [
            'openid',
            'profile',
            'w_member_social',
        ]);

        return match ($provider) {
            // "public_profile" and "email" are intentionally not requested:
            // the page publishing flow does not need them and apps without
            // those permissions reject the whole dialog with "Invalid Scopes".
            SocialProvider::Facebook => $facebook,
            SocialProvider::LinkedInPersonal => $linkedin,
            SocialProvider::LinkedInCompany => array_values(array_unique(array_merge($linkedin, [
                'w_organization_social',
                'r_organization_social',
            ]))),
        };
    }
}
