<?php

namespace App\Services\Publishing;

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Services\Publishing\Contracts\PublishingProvider;
use App\Services\Publishing\Providers\FacebookProvider;
use App\Services\Publishing\Providers\InstagramProvider;
use App\Services\Publishing\Providers\LinkedInProvider;
use App\Services\Publishing\Providers\PinterestProvider;
use App\Services\Publishing\Providers\ThreadsProvider;
use App\Services\Publishing\Providers\TikTokProvider;
use App\Services\Publishing\Providers\YouTubeProvider;
use InvalidArgumentException;

/**
 * Resolves the publishing provider that handles a given social account.
 *
 * New platforms only need to implement PublishingProvider and be registered
 * here; nothing else in the publishing pipeline changes.
 */
class ProviderManager
{
    /** @var array<string, PublishingProvider> */
    private array $providers = [];

    public function __construct()
    {
        $this->register(new FacebookProvider);
        $this->register(new InstagramProvider);
        $this->register(new ThreadsProvider);
        $this->register(new LinkedInProvider);
        $this->register(app(YouTubeProvider::class));
        $this->register(new PinterestProvider);
        $this->register(new TikTokProvider);
    }

    public function register(PublishingProvider $provider): void
    {
        $this->providers[$provider->driver()] = $provider;
    }

    public function forProvider(SocialProvider $provider): PublishingProvider
    {
        return $this->providers[$provider->driver()]
            ?? throw new InvalidArgumentException("No publishing provider registered for [{$provider->value}].");
    }

    public function forAccount(SocialAccount $account): PublishingProvider
    {
        return $this->forProvider($account->provider);
    }

    /**
     * @return array<string, PublishingProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }
}
