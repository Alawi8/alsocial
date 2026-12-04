<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class FacebookProvider extends AbstractProvider
{
    private function graphVersion(): string
    {
        return (string) config('services.facebook.graph_version', 'v21.0');
    }

    public function driver(): string
    {
        return 'facebook';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::Facebook;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if ($account->provider !== SocialProvider::Facebook) {
            $errors[] = __('posts.validation.provider_mismatch');
        }

        if ($account->account_type !== 'page') {
            $errors[] = __('posts.validation.facebook_page_required');
        }

        if ($post->media->where('type', 'image')->count() > 10) {
            $errors[] = __('posts.validation.too_many_images', ['limit' => 10]);
        }

        if ($post->media->where('type', 'video')->count() > 1) {
            $errors[] = __('posts.validation.single_video_only');
        }

        if ($post->hasVideo() && $post->media->where('type', 'image')->isNotEmpty()) {
            $errors[] = __('posts.validation.mixed_media_unsupported');
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);
        $pageId = $account->provider_account_id;
        $base = 'https://graph.facebook.com/'.$this->graphVersion().'/'.$pageId;

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['mode' => 'live', 'page_id' => $pageId],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;

        try {
            $video = $post->media->firstWhere('type', 'video');

            if ($video !== null) {
                return $this->publishVideo($post, $video, $base, $token, $startedAt);
            }

            $images = $post->media->where('type', 'image')->values();

            if ($images->isNotEmpty()) {
                return $this->publishPhotos($post, $images, $base, $token, $startedAt);
            }

            return $this->publishText($post, $base, $token, $startedAt);
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => $base],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    private function publishText(Post $post, string $base, string $token, float $startedAt): PublishResult
    {
        $response = Http::timeout(30)->asForm()->post($base.'/feed', [
            'message' => (string) $post->caption,
            'access_token' => $token,
        ]);

        return $this->toResult($response, $startedAt, [
            'endpoint' => 'feed',
            'type' => 'text',
        ]);
    }

    /**
     * @param  Collection<int, PostMedia>  $images
     */
    private function publishPhotos(Post $post, $images, string $base, string $token, float $startedAt): PublishResult
    {
        if ($images->count() === 1) {
            $image = $images->first();
            $path = $this->mediaPath($image);

            if ($path === null) {
                return PublishResult::failure(
                    error: __('posts.errors.media_missing', ['file' => $image->path]),
                    request: ['endpoint' => 'photos'],
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $response = Http::timeout(90)
                ->attach('source', fopen($path, 'r'), basename($path))
                ->post($base.'/photos', [
                    'caption' => (string) $post->caption,
                    'access_token' => $token,
                ]);

            return $this->toResult($response, $startedAt, [
                'endpoint' => 'photos',
                'type' => 'single-image',
            ]);
        }

        $mediaIds = [];

        foreach ($images as $image) {
            $path = $this->mediaPath($image);

            if ($path === null) {
                return PublishResult::failure(
                    error: __('posts.errors.media_missing', ['file' => $image->path]),
                    request: ['endpoint' => 'photos'],
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $response = Http::timeout(90)
                ->attach('source', fopen($path, 'r'), basename($path))
                ->post($base.'/photos', [
                    'published' => 'false',
                    'access_token' => $token,
                ]);

            $body = $response->json() ?? [];

            if (! $response->successful() || empty($body['id'])) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $response->status()),
                    request: ['endpoint' => 'photos', 'stage' => 'upload'],
                    response: $body,
                    httpStatus: $response->status(),
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $mediaIds[] = (string) $body['id'];
        }

        $payload = [
            'message' => (string) $post->caption,
            'access_token' => $token,
        ];

        foreach ($mediaIds as $index => $mediaId) {
            $payload["attached_media[{$index}][media_fbid]"] = $mediaId;
        }

        $response = Http::timeout(45)->asForm()->post($base.'/feed', $payload);

        return $this->toResult($response, $startedAt, [
            'endpoint' => 'feed',
            'type' => 'multi-image',
            'images' => count($mediaIds),
        ]);
    }

    private function publishVideo(Post $post, PostMedia $video, string $base, string $token, float $startedAt): PublishResult
    {
        $path = $this->mediaPath($video);

        if ($path === null) {
            return PublishResult::failure(
                error: __('posts.errors.media_missing', ['file' => $video->path]),
                request: ['endpoint' => 'videos'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $response = Http::timeout(300)
            ->attach('source', fopen($path, 'r'), basename($path))
            ->post($base.'/videos', [
                'description' => (string) $post->caption,
                'access_token' => $token,
            ]);

        return $this->toResult($response, $startedAt, [
            'endpoint' => 'videos',
            'type' => 'video',
        ], fn (string $id) => 'https://www.facebook.com/'.$id);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function toResult(Response $response, float $startedAt, array $summary, ?callable $url = null): PublishResult
    {
        $body = $response->json() ?? [];
        $duration = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $response->successful() || empty($body['id'])) {
            return PublishResult::failure(
                error: $this->errorFromResponse($body, $response->status()),
                request: $summary,
                response: $body,
                httpStatus: $response->status(),
                durationMs: $duration,
            );
        }

        $id = (string) $body['id'];

        return PublishResult::success(
            externalId: $id,
            request: $summary,
            response: $body,
            url: $url !== null ? $url($id) : 'https://www.facebook.com/'.$id,
            httpStatus: $response->status(),
            durationMs: $duration,
        );
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, clicks?: int, source: string}
     */
    public function fetchMetrics(PostTarget $target): array
    {
        if (blank($target->external_post_id)) {
            return $this->emptyMetrics();
        }

        $token = $target->socialAccount?->token?->access_token;

        if (blank($token)) {
            return $this->emptyMetrics();
        }

        $metrics = $this->emptyMetrics();

        try {
            // post_impressions / post_impressions_unique are no longer valid
            // insights metrics for page posts, so only supported metrics are
            // requested and the unsupported ones are flagged as unavailable.
            $insightsResponse = Http::timeout(20)->get(
                'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id.'/insights',
                [
                    'metric' => 'post_reactions_by_type_total,post_engagements,post_clicks',
                    'access_token' => $token,
                ],
            );

            $insights = $insightsResponse->json() ?? [];

            if (! $insightsResponse->successful()) {
                $metrics['source'] = 'error';
                $metrics['error'] = $this->errorFromResponse($insights, $insightsResponse->status());

                return $metrics;
            }

            foreach ($insights['data'] ?? [] as $row) {
                $value = $row['values'][0]['value'] ?? 0;

                if (is_array($value)) {
                    $value = array_sum($value);
                }

                match ($row['name'] ?? '') {
                    'post_reactions_by_type_total' => $metrics['reactions'] = (int) $value,
                    'post_clicks' => $metrics['clicks'] = (int) $value,
                    default => null,
                };
            }

            $metrics['unavailable'] = ['impressions', 'reach'];

            $summaryResponse = Http::timeout(20)->get(
                'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id,
                [
                    'fields' => 'comments.summary(total_count),shares',
                    'access_token' => $token,
                ],
            );

            $summary = $summaryResponse->json() ?? [];

            if (! $summaryResponse->successful()) {
                // Comments/shares need pages_read_user_content; keep the
                // insights data we already have and flag the missing fields.
                $metrics['unavailable'] = array_merge(
                    $metrics['unavailable'] ?? [],
                    ['comments', 'shares'],
                );
                $metrics['warning'] = $this->errorFromResponse($summary, $summaryResponse->status());
                $metrics['source'] = 'api';

                return $metrics;
            }

            $metrics['comments'] = (int) ($summary['comments']['summary']['total_count'] ?? 0);
            $metrics['shares'] = (int) ($summary['shares']['count'] ?? 0);
            $metrics['source'] = 'api';

            return $metrics;
        } catch (ConnectionException $e) {
            return array_merge($this->emptyMetrics(), [
                'source' => 'error',
                'error' => __('posts.errors.connection', ['message' => $e->getMessage()]),
            ]);
        }
    }

    /**
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deletePost(PostTarget $target): array
    {
        if (blank($target->external_post_id)) {
            return ['ok' => false, 'http' => null, 'error' => __('posts.errors.missing_post_id'), 'response' => []];
        }

        $account = $target->socialAccount;

        if ($issue = $this->tokenIssue($account)) {
            return ['ok' => false, 'http' => null, 'error' => $this->tokenError($issue, $account), 'response' => []];
        }

        $response = Http::timeout(30)->delete(
            'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id,
            ['access_token' => (string) $account->token->access_token],
        );

        $body = $response->json() ?? [];
        $ok = $response->successful() && (($body['success'] ?? true) !== false);

        return [
            'ok' => $ok,
            'http' => $response->status(),
            'error' => $ok ? null : $this->errorFromResponse($body, $response->status()),
            'response' => $body,
        ];
    }
}
