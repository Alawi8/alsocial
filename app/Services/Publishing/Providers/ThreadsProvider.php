<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ThreadsProvider extends AbstractProvider
{
    public function driver(): string
    {
        return 'threads';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::Threads;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if (blank($post->caption)) {
            $errors[] = __('posts.validation.threads_text_required');
        }

        if ($post->media->where('type', 'image')->count() > 1) {
            $errors[] = __('posts.validation.threads_single_image');
        }

        if ($post->hasVideo()) {
            $errors[] = __('posts.validation.threads_video_unsupported');
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);
        $userId = $account->provider_account_id;

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['endpoint' => 'threads'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;
        $base = 'https://graph.threads.net/v1.0/'.$userId;

        try {
            $payload = [
                'media_type' => $post->media->isEmpty() ? 'TEXT' : 'IMAGE',
                'text' => (string) $post->caption,
                'access_token' => $token,
            ];

            if ($post->media->isNotEmpty()) {
                $payload['image_url'] = $post->media->first()->url();
            }

            $container = Http::timeout(60)->post($base.'/threads', $payload);
            $containerId = $container->json('id');

            if (! $container->successful() || blank($containerId)) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($container->json() ?? [], $container->status()),
                    request: ['endpoint' => 'threads'],
                    response: $container->json() ?? [],
                    httpStatus: $container->status(),
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $publish = Http::timeout(60)->post($base.'/threads_publish', [
                'creation_id' => $containerId,
                'access_token' => $token,
            ]);

            $body = $publish->json() ?? [];
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            if (! $publish->successful() || empty($body['id'])) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $publish->status()),
                    request: ['endpoint' => 'threads_publish'],
                    response: $body,
                    httpStatus: $publish->status(),
                    durationMs: $duration,
                );
            }

            $threadId = (string) $body['id'];
            $permalink = Http::timeout(20)->get('https://graph.threads.net/v1.0/'.$threadId, [
                'fields' => 'permalink',
                'access_token' => $token,
            ])->json('permalink');

            return PublishResult::success(
                externalId: $threadId,
                request: ['endpoint' => 'threads_publish'],
                response: $body,
                url: $permalink ?: 'https://www.threads.net',
                httpStatus: $publish->status(),
                durationMs: $duration,
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'threads'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, source: string, error?: string, unavailable?: array<int, string>}
     */
    public function fetchMetrics(PostTarget $target): array
    {
        $token = $target->socialAccount?->token?->access_token;

        if (blank($target->external_post_id) || blank($token)) {
            return $this->emptyMetrics();
        }

        $metrics = $this->emptyMetrics();
        $metrics['unavailable'] = ['impressions', 'reach', 'shares'];

        $response = Http::timeout(20)->get(
            'https://graph.threads.net/v1.0/'.$target->external_post_id.'/insights',
            ['metric' => 'views,likes,replies,reposts,quotes', 'access_token' => $token],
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
                'replies' => $metrics['comments'] = $value,
                'reposts' => $metrics['shares'] = $value,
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

        $response = Http::timeout(30)->delete('https://graph.threads.net/v1.0/'.$target->external_post_id, [
            'access_token' => $token,
        ]);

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
