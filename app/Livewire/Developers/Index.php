<?php

namespace App\Livewire\Developers;

use App\Enums\SocialProvider;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Developers')]
class Index extends Component
{
    /**
     * Official developer resources per platform.
     *
     * @return array<int, array<string, mixed>>
     */
    private function platforms(): array
    {
        return [
            [
                'provider' => SocialProvider::Facebook,
                'docs' => 'https://developers.facebook.com/docs/graph-api',
                'links' => [
                    ['label' => 'Meta for Developers', 'url' => 'https://developers.facebook.com/'],
                    ['label' => 'My Apps', 'url' => 'https://developers.facebook.com/apps/'],
                    ['label' => 'Graph API Explorer', 'url' => 'https://developers.facebook.com/tools/explorer/'],
                    ['label' => 'Permissions reference', 'url' => 'https://developers.facebook.com/docs/permissions'],
                    ['label' => 'Facebook Login', 'url' => 'https://developers.facebook.com/docs/facebook-login/'],
                    ['label' => 'Pages API', 'url' => 'https://developers.facebook.com/docs/pages-api/'],
                ],
            ],
            [
                'provider' => SocialProvider::Instagram,
                'docs' => 'https://developers.facebook.com/docs/instagram-platform',
                'links' => [
                    ['label' => 'Instagram Platform', 'url' => 'https://developers.facebook.com/docs/instagram-platform'],
                    ['label' => 'API with Instagram Login', 'url' => 'https://developers.facebook.com/docs/instagram-platform/instagram-api-with-instagram-login'],
                    ['label' => 'Content publishing', 'url' => 'https://developers.facebook.com/docs/instagram-platform/content-publishing'],
                ],
            ],
            [
                'provider' => SocialProvider::Threads,
                'docs' => 'https://developers.facebook.com/docs/threads',
                'links' => [
                    ['label' => 'Threads API', 'url' => 'https://developers.facebook.com/docs/threads'],
                    ['label' => 'Threads API reference', 'url' => 'https://developers.facebook.com/docs/threads/reference'],
                    ['label' => 'Threads use cases', 'url' => 'https://developers.facebook.com/docs/threads/use-cases'],
                ],
            ],
            [
                'provider' => SocialProvider::LinkedInPersonal,
                'docs' => 'https://learn.microsoft.com/en-us/linkedin/marketing/',
                'links' => [
                    ['label' => 'LinkedIn Developers', 'url' => 'https://developer.linkedin.com/'],
                    ['label' => 'My apps', 'url' => 'https://www.linkedin.com/developers/apps'],
                    ['label' => 'OAuth 2.0', 'url' => 'https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow'],
                    ['label' => 'Posts API', 'url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api'],
                    ['label' => 'Videos API', 'url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api'],
                    ['label' => 'Marketing API', 'url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/'],
                ],
            ],
            [
                'provider' => SocialProvider::YouTube,
                'docs' => 'https://developers.google.com/youtube/v3',
                'links' => [
                    ['label' => 'Google Cloud Console', 'url' => 'https://console.cloud.google.com/'],
                    ['label' => 'Credentials', 'url' => 'https://console.cloud.google.com/apis/credentials'],
                    ['label' => 'OAuth consent screen', 'url' => 'https://console.cloud.google.com/apis/credentials/consent'],
                    ['label' => 'YouTube Data API v3', 'url' => 'https://developers.google.com/youtube/v3'],
                    ['label' => 'YouTube Analytics API', 'url' => 'https://developers.google.com/youtube/analytics'],
                    ['label' => 'Quotas', 'url' => 'https://console.cloud.google.com/apis/api/youtube.googleapis.com/quotas'],
                ],
            ],
            [
                'provider' => SocialProvider::Pinterest,
                'docs' => 'https://developers.pinterest.com/docs/api/v5/',
                'links' => [
                    ['label' => 'Pinterest Developers', 'url' => 'https://developers.pinterest.com/'],
                    ['label' => 'My apps', 'url' => 'https://developers.pinterest.com/apps/'],
                    ['label' => 'API v5 reference', 'url' => 'https://developers.pinterest.com/docs/api/v5/'],
                    ['label' => 'Authentication & scopes', 'url' => 'https://developers.pinterest.com/docs/getting-started/authentication/'],
                ],
            ],
            [
                'provider' => SocialProvider::TikTok,
                'docs' => 'https://developers.tiktok.com/doc/content-posting-api-get-started',
                'links' => [
                    ['label' => 'TikTok for Developers', 'url' => 'https://developers.tiktok.com/'],
                    ['label' => 'My apps', 'url' => 'https://developers.tiktok.com/apps/'],
                    ['label' => 'Login Kit for Web', 'url' => 'https://developers.tiktok.com/doc/login-kit-web'],
                    ['label' => 'Content Posting API', 'url' => 'https://developers.tiktok.com/doc/content-posting-api-get-started'],
                    ['label' => 'Direct Post reference', 'url' => 'https://developers.tiktok.com/doc/content-posting-api-reference-direct-post'],
                ],
            ],
        ];
    }

    private function callbackUrl(SocialProvider $provider): string
    {
        return match ($provider) {
            SocialProvider::Facebook => config('services.facebook.redirect') ?: route('social.callback', 'facebook'),
            SocialProvider::Instagram => config('services.instagram.redirect') ?: route('social.callback', 'instagram'),
            SocialProvider::Threads => config('services.threads.redirect') ?: route('social.callback', 'threads'),
            SocialProvider::LinkedInCompany => route('social.callback', 'linkedin_company'),
            SocialProvider::LinkedInPersonal => route('social.callback', 'linkedin_personal'),
            SocialProvider::YouTube => config('services.youtube.redirect') ?: route('social.callback', 'youtube'),
            SocialProvider::Pinterest => config('services.pinterest.redirect') ?: route('social.callback', 'pinterest'),
            SocialProvider::TikTok => config('services.tiktok.redirect') ?: route('social.callback', 'tiktok'),
        };
    }

    private function isConfigured(SocialProvider $provider): bool
    {
        return match ($provider) {
            SocialProvider::Facebook => filled(config('services.facebook.client_id')),
            SocialProvider::Instagram => filled(config('services.instagram.client_id')),
            SocialProvider::Threads => filled(config('services.threads.client_id')),
            SocialProvider::LinkedInPersonal, SocialProvider::LinkedInCompany => filled(config('services.linkedin.client_id')),
            SocialProvider::YouTube => filled(config('services.youtube.client_id')),
            SocialProvider::Pinterest => filled(config('services.pinterest.client_id')),
            SocialProvider::TikTok => filled(config('services.tiktok.client_key')),
        };
    }

    public function render()
    {
        $platforms = collect($this->platforms())->map(function (array $platform) {
            /** @var SocialProvider $provider */
            $provider = $platform['provider'];

            return array_merge($platform, [
                'name' => $provider->label(),
                'callback' => $this->callbackUrl($provider),
                'configured' => $this->isConfigured($provider),
            ]);
        });

        return view('livewire.developers.index', [
            'platforms' => $platforms,
        ]);
    }
}
