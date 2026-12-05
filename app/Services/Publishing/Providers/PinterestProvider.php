<?php

namespace App\Services\Publishing\Providers;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PinterestProvider extends AbstractProvider
{
    public function driver(): string
    {
        return 'pinterest';
    }

    public function supports(SocialProvider $provider): bool
    {
        return $provider === SocialProvider::Pinterest;
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if ($post->media->where('type', 'image')->isEmpty()) {
            $errors[] = __('posts.validation.pinterest_image_required');
        }

        if ($post->media->where('type', 'image')->count() > 1) {
            $errors[] = __('posts.validation.pinterest_single_image');
        }

        $boardId = data_get($post->meta, 'platform_options.pinterest.board_id') ?: data_get($account->meta, 'board_id');

        if (blank($boardId)) {
            $errors[] = __('posts.validation.pinterest_board_missing', ['account' => $account->name]);
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['endpoint' => 'pinterest/pins'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $image = $post->media->firstWhere('type', 'image');
        $boardId = (string) (data_get($post->meta, 'platform_options.pinterest.board_id') ?: data_get($account->meta, 'board_id'));

        if ($image === null || $boardId === '') {
            return PublishResult::failure(
                error: __('posts.validation.pinterest_image_required'),
                request: ['endpoint' => 'pinterest/pins'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;
        $caption = (string) $post->caption;
        $title = Str::limit(trim(Str::before($caption, "\n")) ?: 'Pin from AlSocial', 95, '');

        try {
            $response = Http::withToken($token)->timeout(45)->post('https://api.pinterest.com/v5/pins', [
                'board_id' => $boardId,
                'title' => $title,
                'description' => $caption,
                'media_source' => [
                    'source_type' => 'image_url',
                    'url' => $image->url(),
                ],
            ]);

            $body = $response->json() ?? [];
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            if (! $response->successful() || empty($body['id'])) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $response->status()),
                    request: ['endpoint' => 'pinterest/pins', 'board_id' => $boardId],
                    response: $body,
                    httpStatus: $response->status(),
                    durationMs: $duration,
                );
            }

            return PublishResult::success(
                externalId: (string) $body['id'],
                request: ['endpoint' => 'pinterest/pins', 'board_id' => $boardId],
                response: $body,
                url: 'https://www.pinterest.com/pin/'.$body['id'].'/',
                httpStatus: $response->status(),
                durationMs: $duration,
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'pinterest/pins'],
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
        $metrics['unavailable'] = ['reach', 'reactions', 'comments', 'shares'];

        $response = Http::withToken($token)->timeout(30)->get(
            'https://api.pinterest.com/v5/pins/'.$target->external_post_id.'/analytics',
            [
                'start_date' => now()->subDays(30)->toDateString(),
                'end_date' => now()->toDateString(),
                'metric_types' => 'IMPRESSIONS,SAVES,CLICKTHROUGH',
            ],
        );

        $body = $response->json() ?? [];

        if (! $response->successful()) {
            $metrics['source'] = 'error';
            $metrics['error'] = $this->errorFromResponse($body, $response->status());

            return $metrics;
        }

        $summary = collect($body['summary_metrics'] ?? []);

        $metrics['impressions'] = (int) $summary->firstWhere('metric_type', 'IMPRESSIONS')['value']
            ?? (int) ($summary->firstWhere('metric_type', 'IMPRESSION')['value'] ?? 0);
        $metrics['shares'] = (int) ($summary->firstWhere('metric_type', 'SAVES')['value'] ?? 0);
        $metrics['clicks'] = (int) ($summary->firstWhere('metric_type', 'CLICKTHROUGH')['value'] ?? 0);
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

        $response = Http::withToken($token)->timeout(30)->delete(
            'https://api.pinterest.com/v5/pins/'.$target->external_post_id,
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
