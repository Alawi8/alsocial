<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TikTokProvider extends AbstractProvider
{
    private const API = 'https://open.tiktokapis.com';

    public function driver(): string
    {
        return 'tiktok';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::TikTok;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if ($post->media->where('type', 'video')->isEmpty()) {
            $errors[] = __('posts.validation.tiktok_video_required');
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
                error: __('posts.validation.tiktok_video_required'),
                request: ['endpoint' => 'tiktok/video/init'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['endpoint' => 'tiktok/video/init'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $path = $this->mediaPath($video);

        if ($path === null) {
            return PublishResult::failure(
                error: __('posts.errors.media_missing', ['file' => $video->path]),
                request: ['endpoint' => 'tiktok/video/init'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;
        $size = (int) filesize($path);
        $options = (array) data_get($post->meta, 'platform_options.tiktok', []);

        try {
            [$chunkSize, $chunkCount] = $this->chunkPlan($size);

            $init = Http::withToken($token)
                ->acceptJson()
                ->timeout(60)
                ->post(self::API.'/v2/post/publish/video/init/', [
                    'post_info' => [
                        'title' => mb_substr((string) $post->caption, 0, 2200),
                        'privacy_level' => (string) ($options['privacy'] ?? config('services.tiktok.privacy_level', 'PUBLIC_TO_EVERYONE')),
                        'disable_comment' => ! ($options['allow_comments'] ?? true),
                        'disable_duet' => ! ($options['allow_duet'] ?? true),
                        'disable_stitch' => ! ($options['allow_stitch'] ?? true),
                    ],
                    'source_info' => [
                        'source' => 'FILE_UPLOAD',
                        'video_size' => $size,
                        'chunk_size' => $chunkSize,
                        'total_chunk_count' => $chunkCount,
                    ],
                ]);

            $body = $init->json() ?? [];
            $publishId = data_get($body, 'data.publish_id');
            $uploadUrl = data_get($body, 'data.upload_url');

            if (! $init->successful() || blank($publishId) || blank($uploadUrl)) {
                return PublishResult::failure(
                    error: (string) (data_get($body, 'error.message') ?: 'TikTok publish init failed.'),
                    request: ['endpoint' => 'tiktok/video/init'],
                    response: $body,
                    httpStatus: $init->status(),
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            for ($index = 0; $index < $chunkCount; $index++) {
                $first = $index * $chunkSize;
                $length = min($chunkSize, $size - $first);
                $chunk = file_get_contents($path, false, null, $first, $length);

                $upload = Http::withHeaders([
                    'Content-Type' => 'video/mp4',
                    'Content-Length' => (string) $length,
                    'Content-Range' => 'bytes '.$first.'-'.($first + $length - 1).'/'.$size,
                ])->timeout(600)->withBody((string) $chunk, 'video/mp4')->put($uploadUrl);

                if (! $upload->successful()) {
                    return PublishResult::failure(
                        error: 'TikTok upload failed (HTTP '.$upload->status().').',
                        request: ['endpoint' => 'tiktok/upload', 'chunk' => $index + 1],
                        response: $upload->json() ?? [],
                        httpStatus: $upload->status(),
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                }
            }

            $status = $this->waitForPublish($token, (string) $publishId);

            if ($status !== 'PUBLISH_COMPLETE') {
                return PublishResult::failure(
                    error: __('posts.errors.tiktok_publish_failed', ['status' => $status ?? 'unknown']),
                    request: ['endpoint' => 'tiktok/status'],
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            return PublishResult::success(
                externalId: (string) $publishId,
                request: ['endpoint' => 'tiktok/video/init', 'chunks' => $chunkCount],
                response: ['publish_id' => $publishId],
                url: 'https://www.tiktok.com',
                httpStatus: 200,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'tiktok'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    /**
     * TikTok requires chunk sizes between 5 MB and 64 MB (single chunk for
     * smaller files), and at most 1000 chunks.
     *
     * @return array{0: int, 1: int}
     */
    private function chunkPlan(int $size): array
    {
        if ($size <= 5 * 1024 * 1024) {
            return [max($size, 1), 1];
        }

        $chunk = 10 * 1024 * 1024;
        $count = (int) ceil($size / $chunk);

        return [$chunk, min($count, 1000)];
    }

    private function waitForPublish(string $token, string $publishId): ?string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->post(self::API.'/v2/post/publish/status/fetch/', ['publish_id' => $publishId]);

            $status = data_get($response->json(), 'data.status');

            if (in_array($status, ['PUBLISH_COMPLETE', 'FAILED'], true)) {
                return (string) $status;
            }

            sleep(3);
        }

        return null;
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, source: string, error?: string, unavailable?: array<int, string>}
     */
    public function fetchMetrics(PostTarget $target): array
    {
        return array_merge($this->emptyMetrics(), [
            'source' => 'unavailable',
            'error' => __('posts.errors.tiktok_metrics_unavailable'),
            'unavailable' => ['impressions', 'reach', 'reactions', 'comments', 'shares'],
        ]);
    }

    /**
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deletePost(PostTarget $target): array
    {
        // The TikTok Content Posting API does not expose a delete endpoint.
        return [
            'ok' => false,
            'http' => null,
            'error' => __('posts.errors.tiktok_delete_unsupported'),
            'response' => [],
        ];
    }
}
