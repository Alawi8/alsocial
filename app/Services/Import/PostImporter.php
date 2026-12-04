<?php

namespace App\Services\Import;

use App\Enums\PostStatus;
use App\Enums\PublishStatus;
use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishing\ProviderManager;
use App\Services\Publishing\Providers\YouTubeProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Imports the posts/videos that already exist on the connected platforms so
 * they show up in AlSocial (and can be deleted from here).
 */
class PostImporter
{
    public function __construct(private readonly ProviderManager $providers) {}

    /**
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function importAll(User $user, int $limit = 25): array
    {
        $summary = ['imported' => 0, 'skipped' => 0, 'errors' => []];

        $accounts = $user->socialAccounts()->with('token')->get();

        foreach ($accounts as $account) {
            try {
                $items = match ($account->provider) {
                    SocialProvider::Facebook => $this->facebookItems($account, $limit),
                    SocialProvider::YouTube => $this->youtubeItems($account, $limit),
                    SocialProvider::LinkedInCompany => $this->linkedInCompanyItems($account, $limit),
                    SocialProvider::LinkedInPersonal => throw new \RuntimeException(
                        __('posts.import.linkedin_personal_unavailable'),
                    ),
                };
            } catch (Throwable $e) {
                $summary['errors'][] = $account->name.': '.$e->getMessage();

                continue;
            }

            foreach ($items as $item) {
                if ($this->alreadyImported($account, $item['external_id'])) {
                    $summary['skipped']++;

                    continue;
                }

                $this->store($account, $item);
                $summary['imported']++;
            }
        }

        return $summary;
    }

    /**
     * @return array<int, array{external_id: string, caption: string, url: string|null, published_at: Carbon|null}>
     */
    private function facebookItems(SocialAccount $account, int $limit): array
    {
        $token = $account->token?->access_token;

        if (blank($token)) {
            throw new \RuntimeException(__('posts.errors.missing_token', ['account' => $account->name]));
        }

        $response = Http::timeout(30)->get(
            'https://graph.facebook.com/'.config('services.facebook.graph_version', 'v21.0').'/'.$account->provider_account_id.'/posts',
            [
                'fields' => 'id,message,created_time,permalink_url',
                'limit' => $limit,
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            throw new \RuntimeException(
                (string) (data_get($response->json(), 'error.message') ?: 'Facebook import failed.'),
            );
        }

        return collect($response->json('data', []))->map(fn (array $row) => [
            'external_id' => (string) $row['id'],
            'caption' => (string) ($row['message'] ?? ''),
            'url' => $row['permalink_url'] ?? null,
            'published_at' => isset($row['created_time']) ? Carbon::parse($row['created_time']) : null,
        ])->all();
    }

    /**
     * @return array<int, array{external_id: string, caption: string, url: string|null, published_at: Carbon|null}>
     */
    private function youtubeItems(SocialAccount $account, int $limit): array
    {
        /** @var YouTubeProvider $provider */
        $provider = $this->providers->forAccount($account);

        return collect($provider->listVideos($account, $limit))->map(fn (array $video) => [
            'external_id' => $video['id'],
            'caption' => $video['title'],
            'is_short' => (bool) $video['is_short'],
            'url' => $video['url'],
            'published_at' => $video['published_at'] ? Carbon::parse($video['published_at']) : null,
        ])->all();
    }

    /**
     * @return array<int, array{external_id: string, caption: string, url: string|null, published_at: Carbon|null}>
     */
    private function linkedInCompanyItems(SocialAccount $account, int $limit): array
    {
        $token = $account->token?->access_token;

        if (blank($token)) {
            throw new \RuntimeException(__('posts.errors.missing_token', ['account' => $account->name]));
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => (string) config('services.linkedin.api_version', '202611'),
        ])->timeout(30)->get('https://api.linkedin.com/rest/posts', [
            'q' => 'author',
            'author' => 'urn:li:organization:'.$account->provider_account_id,
            'count' => $limit,
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException(
                (string) (data_get($response->json(), 'message') ?: 'LinkedIn import failed.'),
            );
        }

        return collect($response->json('elements', []))->map(function (array $row) {
            $urn = (string) ($row['id'] ?? '');

            return [
                'external_id' => $urn,
                'caption' => (string) ($row['commentary'] ?? ''),
                'url' => $urn === '' ? null : 'https://www.linkedin.com/feed/update/'.$urn,
                'published_at' => isset($row['publishedAt']) ? Carbon::createFromTimestampMs((int) $row['publishedAt']) : null,
            ];
        })->filter(fn (array $row) => $row['external_id'] !== '')->values()->all();
    }

    private function alreadyImported(SocialAccount $account, string $externalId): bool
    {
        return PostTarget::query()
            ->where('social_account_id', $account->id)
            ->where('external_post_id', $externalId)
            ->exists();
    }

    /**
     * @param  array{external_id: string, caption: string, url: string|null, published_at: Carbon|null}  $item
     */
    private function store(SocialAccount $account, array $item): void
    {
        $post = Post::create([
            'user_id' => $account->user_id,
            'caption' => $item['caption'] !== '' ? $item['caption'] : __('posts.import.untitled'),
            'status' => PostStatus::Published,
            'published_at' => $item['published_at'] ?? now(),
            'timezone' => config('app.timezone'),
            'meta' => ['imported' => true],
        ]);

        $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => PublishStatus::Published,
            'external_post_id' => $item['external_id'],
            'external_url' => $item['url'],
            'published_at' => $item['published_at'] ?? now(),
            'meta' => array_filter([
                'imported' => true,
                'is_short' => $item['is_short'] ?? null,
            ]),
        ]);
    }
}
