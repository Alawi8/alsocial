<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\OAuth\InstagramOAuthClient;
use App\Services\OAuth\LinkedInOAuthClient;
use App\Services\OAuth\PinterestOAuthClient;
use App\Services\OAuth\ThreadsOAuthClient;
use App\Services\OAuth\TikTokOAuthClient;
use App\Services\OAuth\YouTubeOAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    public function __construct(
        private readonly LinkedInOAuthClient $linkedin,
        private readonly YouTubeOAuthClient $youtube,
        private readonly ThreadsOAuthClient $threads,
        private readonly PinterestOAuthClient $pinterest,
        private readonly TikTokOAuthClient $tiktok,
        private readonly InstagramOAuthClient $instagram,
    ) {}

    /**
     * Send the user to the platform OAuth screen.
     */
    public function redirect(string $provider): RedirectResponse
    {
        $enum = $this->resolveProvider($provider);

        if ($enum === SocialProvider::LinkedInCompany && ! config('services.linkedin.company_enabled')) {
            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.company_disabled'));
        }

        if ($enum === SocialProvider::Instagram && ! config('services.instagram.enabled')) {
            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.instagram_disabled'));
        }

        if (! $this->hasCredentials($enum)) {
            return redirect()
                ->route('accounts.index')
                ->with('error', __('accounts.credentials_missing', ['platform' => $enum->shortName()]));
        }

        if ($enum->driver() === 'tiktok') {
            $state = Str::random(40);
            $redirectUri = config('services.tiktok.redirect') ?: route('social.callback', 'tiktok');

            session([
                'tiktok_oauth_state' => $state,
                'tiktok_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->tiktok->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        if ($enum->driver() === 'threads') {
            $state = Str::random(40);
            $redirectUri = config('services.threads.redirect') ?: route('social.callback', 'threads');

            session([
                'threads_oauth_state' => $state,
                'threads_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->threads->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        if ($enum->driver() === 'pinterest') {
            $state = Str::random(40);
            $redirectUri = config('services.pinterest.redirect') ?: route('social.callback', 'pinterest');

            session([
                'pinterest_oauth_state' => $state,
                'pinterest_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->pinterest->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        if ($enum->driver() === 'youtube') {
            $state = Str::random(40);
            $redirectUri = $this->youtubeRedirectUri();

            Log::info('youtube oauth redirect', ['redirect_uri' => $redirectUri, 'scopes' => $this->scopes($enum)]);

            session([
                'youtube_oauth_state' => $state,
                'youtube_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->youtube->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        if ($enum->driver() === 'linkedin') {
            $state = Str::random(40);
            $redirectUri = $this->linkedInRedirectUri($enum);

            Log::info('linkedin oauth redirect', [
                'provider' => $enum->value,
                'redirect_uri' => $redirectUri,
            ]);

            session([
                'linkedin_oauth_state' => $state,
                'linkedin_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->linkedin->authorizationUrl($this->scopes($enum), $state, $redirectUri),
            );
        }

        if ($enum->driver() === 'instagram') {
            $state = Str::random(40);
            $redirectUri = $this->instagramRedirectUri();

            session([
                'instagram_oauth_state' => $state,
                'instagram_oauth_redirect' => $redirectUri,
            ]);

            return redirect()->away(
                $this->instagram->authorizationUrl($this->scopes($enum), $state, $redirectUri),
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
            $accounts = match ($enum->driver()) {
                'linkedin' => $this->handleLinkedInCallback($enum, $request),
                'youtube' => $this->handleYouTubeCallback($request),
                'instagram' => $this->handleInstagramCallback($request),
                'threads' => $this->handleThreadsCallback($request),
                'pinterest' => $this->handlePinterestCallback($request),
                'tiktok' => $this->handleTikTokCallback($request),
                default => $this->handleFacebookCallback($enum),
            };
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
        $version = config('services.facebook.graph_version', 'v21.0');

        $response = Http::timeout(30)->get(
            'https://graph.facebook.com/'.$version.'/me/accounts',
            [
                'access_token' => $remote->token,
                'fields' => 'id,name,access_token,picture',
                'limit' => 100,
            ],
        );

        $body = $response->json() ?? [];

        Log::info('facebook /me/accounts response', [
            'status' => $response->status(),
            'page_count' => count($body['data'] ?? []),
            'error' => data_get($body, 'error.message'),
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException(
                data_get($body, 'error.message', 'Facebook Graph API error '.$response->status()),
            );
        }

        $pages = $body['data'] ?? [];

        if ($pages === []) {
            // Pages owned by a Business Portfolio are often missing from
            // /me/accounts, so look them up through the Business Manager API.
            $pages = $this->facebookBusinessPages($version, (string) $remote->token);

            Log::info('facebook business pages fallback', ['page_count' => count($pages)]);
        }

        if ($pages === []) {
            $granted = $this->facebookGrantedPermissions($version, (string) $remote->token);

            Log::warning('facebook returned no pages', ['granted' => $granted]);

            throw new \RuntimeException(__('accounts.no_pages_detail', [
                'scopes' => $granted === [] ? '—' : implode(', ', $granted),
            ]));
        }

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
     * Pages managed through a Business Portfolio are returned by the Business
     * Manager API rather than by /me/accounts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function facebookBusinessPages(string $version, string $token): array
    {
        $response = Http::timeout(30)->get('https://graph.facebook.com/'.$version.'/me/businesses', [
            'access_token' => $token,
            'fields' => 'id,name,owned_pages{id,name,access_token,picture},client_pages{id,name,access_token,picture}',
            'limit' => 100,
        ]);

        $body = $response->json() ?? [];

        Log::info('facebook /me/businesses response', [
            'status' => $response->status(),
            'business_count' => count($body['data'] ?? []),
            'error' => data_get($body, 'error.message'),
        ]);

        $pages = [];

        foreach ($body['data'] ?? [] as $business) {
            foreach (['owned_pages', 'client_pages'] as $key) {
                foreach (data_get($business, $key.'.data', []) as $page) {
                    if (isset($page['id'])) {
                        $pages[(string) $page['id']] = $page;
                    }
                }
            }
        }

        return array_values($pages);
    }

    /**
     * @return array<int, string>
     */
    private function facebookGrantedPermissions(string $version, string $token): array
    {
        $response = Http::timeout(20)->get('https://graph.facebook.com/'.$version.'/me/permissions', [
            'access_token' => $token,
        ]);

        return collect($response->json('data', []))
            ->where('status', 'granted')
            ->pluck('permission')
            ->values()
            ->all();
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

    /**
     * @return array<int, SocialAccount>
     */
    private function handleInstagramCallback(Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('instagram_oauth_state');
        $redirectUri = $request->session()->pull('instagram_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $short = $this->instagram->exchangeCode((string) $request->query('code'), $redirectUri);
        $long = $this->instagram->longLivedToken($short['access_token']);
        $profile = $this->instagram->profile($long['access_token']);
        $expiresAt = now()->addSeconds((int) ($long['expires_in'] ?? 5184000));

        $user = $request->user();

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::Instagram,
                'provider_account_id' => $profile['id'],
            ],
            [
                'name' => $profile['username'] ?? 'Instagram Account',
                'username' => $profile['username'],
                'avatar_url' => $profile['avatar'],
                'account_type' => 'business',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => ['connected_via' => 'oauth'],
            ],
        );

        $account->token()->create([
            'access_token' => $long['access_token'],
            'refresh_token' => null,
            'token_type' => 'Bearer',
            'scopes' => ['instagram_business_basic', 'instagram_business_content_publish'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return [$account];
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handleThreadsCallback(Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('threads_oauth_state');
        $redirectUri = $request->session()->pull('threads_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $short = $this->threads->exchangeCode((string) $request->query('code'), $redirectUri);
        $long = $this->threads->longLivedToken($short['access_token']);
        $profile = $this->threads->profile($long['access_token']);
        $expiresAt = now()->addSeconds((int) ($long['expires_in'] ?? 5184000));

        $user = $request->user();

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::Threads,
                'provider_account_id' => $profile['id'],
            ],
            [
                'name' => $profile['username'] ?? 'Threads Account',
                'username' => $profile['username'],
                'avatar_url' => $profile['avatar'],
                'account_type' => 'profile',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => ['connected_via' => 'oauth'],
            ],
        );

        $account->token()->create([
            'access_token' => $long['access_token'],
            'refresh_token' => null,
            'token_type' => 'Bearer',
            'scopes' => ['threads_basic', 'threads_content_publish'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return [$account];
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handlePinterestCallback(Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('pinterest_oauth_state');
        $redirectUri = $request->session()->pull('pinterest_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $token = $this->pinterest->exchangeCode((string) $request->query('code'), $redirectUri);
        $profile = $this->pinterest->user($token['access_token']);
        $boards = $this->pinterest->boards($token['access_token']);

        if ($boards === []) {
            throw new \RuntimeException(__('accounts.pinterest_no_boards'));
        }

        $expiresAt = now()->addSeconds((int) ($token['expires_in'] ?? 2592000));
        $user = $request->user();

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::Pinterest,
                'provider_account_id' => (string) ($profile['username'] ?? 'pinterest'),
            ],
            [
                'name' => $profile['username'] ?? 'Pinterest Account',
                'username' => $profile['username'],
                'avatar_url' => $profile['avatar'],
                'account_type' => 'boards',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => [
                    'connected_via' => 'oauth',
                    'board_id' => $boards[0]['id'],
                    'board_name' => $boards[0]['name'],
                    'boards' => $boards,
                ],
            ],
        );

        $account->token()->create([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? null,
            'token_type' => 'Bearer',
            'scopes' => ['boards:read', 'pins:read', 'pins:write'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return [$account];
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handleTikTokCallback(Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('tiktok_oauth_state');
        $redirectUri = $request->session()->pull('tiktok_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $token = $this->tiktok->exchangeCode((string) $request->query('code'), $redirectUri);
        $profile = $this->tiktok->profile($token['access_token']);
        $expiresAt = now()->addSeconds((int) ($token['expires_in'] ?? 86400));

        $user = $request->user();

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::TikTok,
                'provider_account_id' => $profile['open_id'],
            ],
            [
                'name' => $profile['display_name'] ?? 'TikTok Account',
                'username' => null,
                'avatar_url' => $profile['avatar'],
                'account_type' => 'profile',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => [
                    'connected_via' => 'oauth',
                    'open_id' => $token['open_id'] ?? $profile['open_id'],
                ],
            ],
        );

        $account->token()->create([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? null,
            'token_type' => 'Bearer',
            'scopes' => ['user.info.basic', 'video.publish', 'video.upload'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return [$account];
    }

    /**
     * @return array<int, SocialAccount>
     */
    private function handleYouTubeCallback(Request $request): array
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedState = $request->session()->pull('youtube_oauth_state');
        $redirectUri = $request->session()->pull('youtube_oauth_redirect');

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            throw new \RuntimeException('Invalid OAuth state. Please try connecting again.');
        }

        if (! is_string($redirectUri) || $redirectUri === '') {
            throw new \RuntimeException('Missing OAuth redirect URI. Please try connecting again.');
        }

        $token = $this->youtube->exchangeCode((string) $request->query('code'), $redirectUri);
        $channel = $this->youtube->channel($token['access_token']);

        /** @var User $user */
        $user = $request->user();

        return [$this->connectYouTube($user, $channel, $token)];
    }

    /**
     * @param  array{id: string, title: string, thumb: string|null, uploads_playlist: string|null}  $channel
     * @param  array{access_token: string, refresh_token: string|null, expires_in: int|null}  $token
     */
    private function connectYouTube(User $user, array $channel, array $token): SocialAccount
    {
        $expiresAt = now()->addSeconds((int) ($token['expires_in'] ?? 3600));

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => SocialProvider::YouTube,
                'provider_account_id' => $channel['id'],
            ],
            [
                'name' => $channel['title'],
                'username' => null,
                'avatar_url' => $channel['thumb'],
                'account_type' => 'channel',
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => [
                    'connected_via' => 'oauth',
                    'uploads_playlist' => $channel['uploads_playlist'],
                ],
            ],
        );

        $account->token()->create([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? null,
            'token_type' => 'Bearer',
            'scopes' => ['youtube.upload', 'youtube.readonly'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        return $account;
    }

    private function youtubeRedirectUri(): string
    {
        $configured = config('services.youtube.redirect');

        return filled($configured) ? (string) $configured : route('social.callback', 'youtube');
    }

    private function instagramRedirectUri(): string
    {
        $configured = config('services.instagram.redirect');

        return filled($configured) ? (string) $configured : route('social.callback', 'instagram');
    }

    private function resolveProvider(string $provider): SocialProvider
    {
        $enum = SocialProvider::tryFrom($provider);

        abort_if($enum === null, 404);

        return $enum;
    }

    /**
     * LinkedIn compares the redirect URI byte for byte with the value saved in
     * the app dashboard, so the URL can be overridden from .env when the two
     * do not match.
     */
    private function linkedInRedirectUri(SocialProvider $provider): string
    {
        $configured = $provider === SocialProvider::LinkedInCompany
            ? config('services.linkedin.redirect_company')
            : config('services.linkedin.redirect');

        if (filled($configured)) {
            return (string) $configured;
        }

        return route('social.callback', $provider->value);
    }

    private function hasCredentials(SocialProvider $provider): bool
    {
        if ($provider->driver() === 'linkedin') {
            return $this->linkedin->configured();
        }

        if ($provider->driver() === 'youtube') {
            return $this->youtube->configured();
        }

        if ($provider->driver() === 'threads') {
            return $this->threads->configured();
        }

        if ($provider->driver() === 'pinterest') {
            return $this->pinterest->configured();
        }

        if ($provider->driver() === 'tiktok') {
            return $this->tiktok->configured();
        }

        if ($provider->driver() === 'instagram') {
            return (bool) config('services.instagram.enabled')
                && $this->instagram->configured();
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

        $threads = (array) config('services.threads.scopes', [
            'threads_basic',
            'threads_content_publish',
        ]);

        $pinterest = (array) config('services.pinterest.scopes', [
            'boards:read',
            'pins:read',
            'pins:write',
        ]);

        return match ($provider) {
            // "public_profile" and "email" are intentionally not requested:
            // the page publishing flow does not need them and apps without
            // those permissions reject the whole dialog with "Invalid Scopes".
            SocialProvider::Facebook => $facebook,
            SocialProvider::Instagram => (array) config('services.instagram.scopes', [
                'instagram_business_basic',
                'instagram_business_content_publish',
                'instagram_business_manage_insights',
            ]),
            SocialProvider::Threads => $threads,
            SocialProvider::Pinterest => $pinterest,
            SocialProvider::TikTok => (array) config('services.tiktok.scopes', [
                'user.info.basic',
                'video.publish',
                'video.upload',
            ]),
            SocialProvider::LinkedInPersonal => $linkedin,
            SocialProvider::LinkedInCompany => array_values(array_unique(array_merge($linkedin, [
                'w_organization_social',
                'r_organization_social',
            ]))),
            SocialProvider::YouTube => (array) config('services.youtube.scopes', [
                'https://www.googleapis.com/auth/youtube.upload',
                'https://www.googleapis.com/auth/youtube.readonly',
            ]),
        };
    }
}
