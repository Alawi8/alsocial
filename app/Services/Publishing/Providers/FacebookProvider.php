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
     * Best-effort Facebook post insights.
     *
     * Meta deprecated several post level metrics, so every metric is requested
     * on its own and the ones the API refuses are reported as unavailable.
     *
     * @return array<string, mixed>
     */
    public function fetchMetrics(PostTarget $target): array
    {
        $metrics = $this->emptyMetrics();

        if (blank($target->external_post_id)) {
            $metrics['unavailable'] = ['all'];

            return $metrics;
        }

        $token = $target->socialAccount?->token?->access_token;

        if (blank($token)) {
            $metrics['unavailable'] = ['all'];

            return $metrics;
        }

        $base = 'https://graph.facebook.com/'.$this->graphVersion().'/'.$target->external_post_id;
        $unavailable = [];
        $errors = [];
        $reasons = [];

        // Probe the object first: deleted posts or missing page permissions make
        // every insights call fail, which only produces noise.
        $probe = Http::timeout(15)->get($base, [
            'fields' => 'id',
            'access_token' => $token,
        ]);

        if (! $probe->successful() || blank($probe->json('id'))) {
            $message = (string) data_get($probe->json(), 'error.message');
            $reason = $this->classifyError($message);

            return array_merge($metrics, [
                'source' => 'error',
                'error' => __('analytics.reasons.'.$reason),
                'unavailable' => ['all'],
                'errors' => ['object' => $message],
                'reasons' => ['all' => $reason],
            ]);
        }

        $shares = Http::timeout(20)->get($base, [
            'fields' => 'shares',
            'access_token' => $token,
        ]);

        if ($shares->successful()) {
            $metrics['shares'] = (int) data_get($shares->json() ?? [], 'shares.count', 0);
        } else {
            $unavailable[] = 'shares';
            $errors['shares'] = $this->errorFromResponse($shares->json() ?? [], $shares->status());
            $reasons['shares'] = $this->classifyError($errors['shares']);
        }

        $reactions = Http::timeout(20)->get($base, [
            // Reactions on Page posts require pages_read_user_content.
            'fields' => 'reactions.summary(total_count).limit(0),permalink_url',
            'access_token' => $token,
        ]);

        if ($reactions->successful()) {
            $body = $reactions->json() ?? [];
            $metrics['reactions'] = (int) data_get($body, 'reactions.summary.total_count', 0);
            $metrics['url'] = data_get($body, 'permalink_url');
        } else {
            $unavailable[] = 'reactions';
            $errors['reactions'] = $this->errorFromResponse($reactions->json() ?? [], $reactions->status());
            $reasons['reactions'] = $this->classifyError($errors['reactions']);
        }

        $comments = Http::timeout(20)->get($base, [
            'fields' => 'comments.summary(total_count).limit(0)',
            'access_token' => $token,
        ]);

        if ($comments->successful()) {
            $metrics['comments'] = (int) data_get($comments->json() ?? [], 'comments.summary.total_count', 0);
        } else {
            $unavailable[] = 'comments';
            $errors['comments'] = $this->errorFromResponse($comments->json() ?? [], $comments->status());
            $reasons['comments'] = $this->classifyError($errors['comments']);
        }

        $succeeded = $shares->successful() || $reactions->successful() || $comments->successful();

        $insights = [
            'impressions' => 'post_impressions',
            'reach' => 'post_impressions_unique',
            'clicks' => 'post_clicks',
            'video_views' => 'post_video_views',
            'engagement' => 'post_engagements',
        ];

        foreach ($insights as $key => $metric) {
            $response = Http::timeout(20)->get($base.'/insights', [
                'metric' => $metric,
                'period' => 'lifetime',
                'access_token' => $token,
            ]);

            $value = data_get($response->json(), 'data.0.values.0.value', 0);

            if ($response->successful()) {
                // A valid metric with no data yet returns an empty list.
                $metrics[$key] = is_numeric($value) ? (int) $value : 0;
                $succeeded = true;
            } else {
                $unavailable[] = $key;
                $errors[$key] = $this->errorFromResponse($response->json() ?? [], $response->status());
                $reasons[$key] = $this->classifyError($errors[$key]);
            }
        }

        $breakdown = Http::timeout(20)->get($base.'/insights', [
            'metric' => 'post_reactions_by_type_total',
            'period' => 'lifetime',
            'access_token' => $token,
        ]);

        $value = data_get($breakdown->json(), 'data.0.values.0.value');

        if ($breakdown->successful() && is_array($value)) {
            $metrics['breakdown'] = $value;
        }

        $metrics['unavailable'] = array_values(array_unique($unavailable));
        $metrics['errors'] = $errors;
        $metrics['reasons'] = $reasons;
        $metrics['source'] = $unavailable === [] ? 'api' : ($succeeded ? 'partial' : 'error');
        $metrics['error'] = $errors === [] ? null : implode(' | ', array_slice(array_unique($errors), 0, 2));

        return $metrics;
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
