<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class InstagramProvider extends AbstractProvider
{
    private function graphVersion(): string
    {
        return (string) config('services.facebook.graph_version', 'v21.0');
    }

    public function driver(): string
    {
        return 'instagram';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::Instagram;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if ($post->media->isEmpty()) {
            $errors[] = __('posts.validation.instagram_media_required');
        }

        if ($post->media->where('type', 'image')->count() > 10) {
            $errors[] = __('posts.validation.too_many_images', ['limit' => 10]);
        }

        if ($post->hasVideo() && $post->media->count() > 1) {
            $errors[] = __('posts.validation.single_video_only');
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);
        $igId = $account->provider_account_id;

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['endpoint' => 'instagram/media'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;
        $base = 'https://graph.facebook.com/'.$this->graphVersion().'/'.$igId;

        try {
            $video = $post->media->firstWhere('type', 'video');

            if ($video !== null) {
                $container = Http::timeout(60)->post($base.'/media', [
                    'media_type' => 'REELS',
                    'video_url' => $video->url(),
                    'caption' => (string) $post->caption,
                    'share_to_feed' => 'true',
                    'access_token' => $token,
                ]);

                $containerId = $container->json('id');

                if (! $container->successful() || blank($containerId)) {
                    return PublishResult::failure(
                        error: $this->errorFromResponse($container->json() ?? [], $container->status()),
                        request: ['endpoint' => 'instagram/media', 'type' => 'reel'],
                        response: $container->json() ?? [],
                        httpStatus: $container->status(),
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                }

                $this->waitForContainer($containerId, $token);
            } else {
                $images = $post->media->where('type', 'image')->values();

                if ($images->count() === 1) {
                    $container = Http::timeout(60)->post($base.'/media', [
                        'image_url' => $images->first()->url(),
                        'caption' => (string) $post->caption,
                        'access_token' => $token,
                    ]);
                } else {
                    $children = [];

                    foreach ($images as $image) {
                        $item = Http::timeout(60)->post($base.'/media', [
                            'image_url' => $image->url(),
                            'is_carousel_item' => 'true',
                            'access_token' => $token,
                        ]);

                        if (! $item->successful() || blank($item->json('id'))) {
                            return PublishResult::failure(
                                error: $this->errorFromResponse($item->json() ?? [], $item->status()),
                                request: ['endpoint' => 'instagram/media', 'type' => 'carousel-item'],
                                response: $item->json() ?? [],
                                httpStatus: $item->status(),
                                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                            );
                        }

                        $children[] = $item->json('id');
                    }

                    $container = Http::timeout(60)->post($base.'/media', [
                        'media_type' => 'CAROUSEL',
                        'children' => implode(',', $children),
                        'caption' => (string) $post->caption,
                        'access_token' => $token,
                    ]);
                }

                if (! $container->successful() || blank($container->json('id'))) {
                    return PublishResult::failure(
                        error: $this->errorFromResponse($container->json() ?? [], $container->status()),
                        request: ['endpoint' => 'instagram/media', 'type' => 'image'],
                        response: $container->json() ?? [],
                        httpStatus: $container->status(),
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                }
            }

            $publish = Http::timeout(60)->post($base.'/media_publish', [
                'creation_id' => $container->json('id'),
                'access_token' => $token,
            ]);

            $body = $publish->json() ?? [];
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            if (! $publish->successful() || empty($body['id'])) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $publish->status()),
                    request: ['endpoint' => 'instagram/media_publish'],
                    response: $body,
                    httpStatus: $publish->status(),
                    durationMs: $duration,
                );
            }

            $mediaId = (string) $body['id'];
            $permalink = Http::timeout(20)->get('https://graph.facebook.com/'.$this->graphVersion().'/'.$mediaId, [
                'fields' => 'permalink',
                'access_token' => $token,
            ])->json('permalink');

            return PublishResult::success(
                externalId: $mediaId,
                request: ['endpoint' => 'instagram/media_publish'],
                response: $body,
                url: $permalink ?: 'https://www.instagram.com/',
                httpStatus: $publish->status(),
                durationMs: $duration,
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'instagram'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    private function waitForContainer(string $containerId, string $token): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $status = Http::timeout(20)->get('https://graph.facebook.com/'.$this->graphVersion().'/'.$containerId, [
                'fields' => 'status_code',
                'access_token' => $token,
            ])->json('status_code');

            if ($status === 'FINISHED' || $status === 'ERROR' || $status === 'EXPIRED') {
                return;
            }

            sleep(3);
        }
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, source: string, error?: string, unavailable?: array<int, string>}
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
        $metrics['unavailable'] = ['impressions', 'reach'];

        $response = Http::timeout(20)->get(
            'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id.'/insights',
            ['metric' => 'likes,comments,shares,saved', 'access_token' => $token],
        );

        $body = $response->json() ?? [];

        if (! $response->successful()) {
            $metrics['source'] = 'error';
            $metrics['error'] = $this->errorFromResponse($body, $response->status());

            return $metrics;
        }

        foreach ($body['data'] ?? [] as $row) {
            $value = (int) ($row['values'][0]['value'] ?? 0);

            match ($row['name'] ?? '') {
                'likes' => $metrics['reactions'] = $value,
                'comments' => $metrics['comments'] = $value,
                'shares' => $metrics['shares'] = $value,
                default => null,
            };
        }

        $metrics['source'] = 'api';

        return $metrics;
    }

    /**
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deletePost(PostTarget $target): array
    {
        $token = $target->socialAccount?->token?->access_token;

        if (blank($target->external_post_id) || blank($token)) {
            return ['ok' => false, 'http' => null, 'error' => __('posts.errors.missing_post_id'), 'response' => []];
        }

        $response = Http::timeout(30)->delete(
            'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id,
            ['access_token' => $token],
        );

        $body = $response->json() ?? [];
        $ok = $response->successful();

        return [
            'ok' => $ok,
            'http' => $response->status(),
            'error' => $ok ? null : $this->errorFromResponse($body, $response->status()),
            'response' => $body,
        ];
    }
}
