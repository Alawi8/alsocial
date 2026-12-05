<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\OAuth\YouTubeOAuthClient;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class YouTubeProvider extends AbstractProvider
{
    public function __construct(private readonly YouTubeOAuthClient $oauth) {}

    public function driver(): string
    {
        return 'youtube';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::YouTube;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if ($post->media->where('type', 'video')->isEmpty()) {
            $errors[] = __('posts.validation.youtube_video_required');
        }

        if ($post->media->where('type', 'video')->count() > 1) {
            $errors[] = __('posts.validation.single_video_only');
        }

        if ($post->media->where('type', 'image')->isNotEmpty()) {
            $errors[] = __('posts.validation.youtube_images_unsupported');
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);
        $video = $post->media->firstWhere('type', 'video');

        if ($video === null) {
            return PublishResult::failure(
                error: __('posts.validation.youtube_video_required'),
                request: ['endpoint' => 'youtube/videos'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        [$token, $tokenError] = $this->accessToken($account);

        if ($token === null) {
            return PublishResult::failure(
                error: $tokenError,
                request: ['endpoint' => 'oauth2/token'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $path = $this->mediaPath($video);

        if ($path === null) {
            return PublishResult::failure(
                error: __('posts.errors.media_missing', ['file' => $video->path]),
                request: ['endpoint' => 'youtube/videos'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $caption = (string) $post->caption;
        $options = (array) data_get($post->meta, 'platform_options.youtube', []);
        $title = Str::limit(trim((string) ($options['title'] ?? '')) ?: (trim(Str::before($caption, "\n")) ?: 'AlSocial video'), 95, '');
        $privacy = (string) ($options['privacy'] ?? config('services.youtube.privacy_status', 'public'));

        try {
            $init = Http::withToken($token)
                ->timeout(60)
                ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                    'snippet' => [
                        'title' => $title,
                        'description' => $caption,
                    ],
                    'status' => [
                        'privacyStatus' => $privacy,
                        'selfDeclaredMadeForKids' => false,
                    ],
                ]);

            $uploadUrl = $init->header('Location');

            if (! $init->successful() || blank($uploadUrl)) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($init->json() ?? [], $init->status()),
                    request: ['endpoint' => 'youtube/videos', 'stage' => 'init'],
                    response: $init->json() ?? [],
                    httpStatus: $init->status(),
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $upload = Http::withToken($token)
                ->timeout(900)
                ->withBody((string) file_get_contents($path), $video->mime_type ?: 'video/mp4')
                ->put($uploadUrl);

            $body = $upload->json() ?? [];
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            if (! $upload->successful() || empty($body['id'])) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $upload->status()),
                    request: ['endpoint' => 'youtube/videos', 'stage' => 'upload'],
                    response: $body,
                    httpStatus: $upload->status(),
                    durationMs: $duration,
                );
            }

            return PublishResult::success(
                externalId: (string) $body['id'],
                request: ['endpoint' => 'youtube/videos', 'title' => $title],
                response: $body,
                url: 'https://www.youtube.com/watch?v='.$body['id'],
                httpStatus: $upload->status(),
                durationMs: $duration,
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'youtube/videos'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, source: string, error?: string, unavailable?: array<int, string>}
     */
    public function fetchMetrics(PostTarget $target): array
    {
        // YouTube Analytics is a separate API with its own approval process.
        return array_merge($this->emptyMetrics(), [
            'source' => 'unavailable',
            'error' => __('posts.errors.youtube_metrics_unavailable'),
            'unavailable' => ['impressions', 'reach', 'reactions', 'comments', 'shares'],
        ]);
    }

    /**
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deletePost(PostTarget $target): array
    {
        if (blank($target->external_post_id)) {
            return ['ok' => false, 'http' => null, 'error' => __('posts.errors.missing_post_id'), 'response' => []];
        }

        [$token, $tokenError] = $this->accessToken($target->socialAccount);

        if ($token === null) {
            return ['ok' => false, 'http' => null, 'error' => $tokenError, 'response' => []];
        }

        $response = Http::withToken($token)
            ->timeout(30)
            ->delete('https://www.googleapis.com/youtube/v3/videos', ['id' => $target->external_post_id]);

        $ok = $response->successful();

        return [
            'ok' => $ok,
            'http' => $response->status(),
            'error' => $ok ? null : $this->errorFromResponse($response->json() ?? [], $response->status()),
            'response' => $response->json() ?? [],
        ];
    }

    /**
     * List the channel's uploaded videos (Shorts included) newest first.
     *
     * @return array<int, array{id: string, title: string, published_at: string|null, thumbnail: string|null, is_short: bool, url: string}>
     */
    public function listVideos(SocialAccount $account, int $limit = 25): array
    {
        [$token, $tokenError] = $this->accessToken($account);

        if ($token === null) {
            throw new \RuntimeException($tokenError);
        }

        $playlistId = data_get($account->meta, 'uploads_playlist');

        if (blank($playlistId)) {
            $channel = Http::withToken($token)->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'contentDetails',
                'mine' => 'true',
            ]);

            $playlistId = $channel->json('items.0.contentDetails.relatedPlaylists.uploads');

            if (filled($playlistId)) {
                $meta = $account->meta ?? [];
                $meta['uploads_playlist'] = $playlistId;
                $account->update(['meta' => $meta]);
            }
        }

        if (blank($playlistId)) {
            throw new \RuntimeException('No uploads playlist found for this YouTube channel.');
        }

        $items = Http::withToken($token)->timeout(30)->get('https://www.googleapis.com/youtube/v3/playlistItems', [
            'part' => 'snippet,contentDetails',
            'playlistId' => $playlistId,
            'maxResults' => min(max($limit, 1), 50),
        ]);

        if (! $items->successful()) {
            throw new \RuntimeException(
                (string) (data_get($items->json(), 'error.message') ?: 'YouTube playlist request failed.'),
            );
        }

        $videos = [];
        $ids = [];

        foreach ($items->json('items', []) as $item) {
            $videoId = $item['contentDetails']['videoId'] ?? $item['snippet']['resourceId']['videoId'] ?? null;

            if ($videoId === null) {
                continue;
            }

            $ids[] = $videoId;
            $videos[$videoId] = [
                'id' => $videoId,
                'title' => (string) ($item['snippet']['title'] ?? ''),
                'published_at' => $item['snippet']['publishedAt'] ?? null,
                'thumbnail' => $item['snippet']['thumbnails']['medium']['url'] ?? null,
                'is_short' => false,
                'url' => 'https://www.youtube.com/watch?v='.$videoId,
            ];
        }

        if ($ids !== []) {
            $details = Http::withToken($token)->timeout(30)->get('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'contentDetails',
                'id' => implode(',', $ids),
            ]);

            foreach ($details->json('items', []) as $video) {
                $id = $video['id'] ?? null;
                $duration = $video['contentDetails']['duration'] ?? null;

                if ($id !== null && isset($videos[$id]) && $duration !== null) {
                    $videos[$id]['is_short'] = $this->isShort($duration);
                }
            }
        }

        return array_values($videos);
    }

    private function isShort(string $isoDuration): bool
    {
        if (! preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $isoDuration, $m)) {
            return false;
        }

        $seconds = ((int) ($m[1] ?? 0)) * 3600 + ((int) ($m[2] ?? 0)) * 60 + ((int) ($m[3] ?? 0));

        return $seconds > 0 && $seconds <= 180;
    }

    /**
     * @return array{0: string|null, 1: string|null} [token, error]
     */
    private function accessToken(SocialAccount $account): array
    {
        $token = $account->token;

        if ($token === null || blank($token->access_token)) {
            return [null, __('posts.errors.missing_token', ['account' => $account->name])];
        }

        if ($token->expires_at === null || $token->expires_at->isFuture()) {
            return [(string) $token->access_token, null];
        }

        if (blank($token->refresh_token)) {
            return [null, __('posts.errors.token_expired', ['account' => $account->name])];
        }

        try {
            $refreshed = $this->oauth->refresh((string) $token->refresh_token);

            $token->update([
                'access_token' => $refreshed['access_token'],
                'expires_at' => now()->addSeconds((int) ($refreshed['expires_in'] ?? 3600)),
                'refreshed_at' => now(),
            ]);

            return [(string) $refreshed['access_token'], null];
        } catch (\Throwable $e) {
            return [null, $e->getMessage()];
        }
    }
}
