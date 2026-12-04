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
use Illuminate\Support\Facades\Http;

class LinkedInProvider extends AbstractProvider
{
    private function apiVersion(): string
    {
        return (string) config('services.linkedin.api_version', '202411');
    }

    public function driver(): string
    {
        return 'linkedin';
    }

    public function supports(SocialProvider $provider): bool
    {
        return in_array($provider, [SocialProvider::LinkedInPersonal, SocialProvider::LinkedInCompany], true);
    }

    /**
     * @return array<int, string>
     */
    public function validate(Post $post, SocialAccount $account): array
    {
        $errors = $this->validateBasics($post, $account);

        if (! $this->supports($account->provider)) {
            $errors[] = __('posts.validation.provider_mismatch');
        }

        if ($post->media->where('type', 'image')->count() > 20) {
            $errors[] = __('posts.validation.too_many_images', ['limit' => 20]);
        }

        if ($post->hasVideo()) {
            $errors[] = __('posts.validation.linkedin_video_unsupported');
        }

        if ($post->hasVideo() && $post->media->where('type', 'image')->isNotEmpty()) {
            $errors[] = __('posts.validation.mixed_media_unsupported');
        }

        return $errors;
    }

    public function publish(Post $post, SocialAccount $account): PublishResult
    {
        $startedAt = microtime(true);
        $author = $this->authorUrn($account);

        if ($issue = $this->tokenIssue($account)) {
            return PublishResult::failure(
                error: $this->tokenError($issue, $account),
                request: ['mode' => 'live', 'author' => $author],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }

        $token = (string) $account->token->access_token;
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => $this->apiVersion(),
        ];

        try {
            $images = $post->media->where('type', 'image')->values();
            $imageUrns = [];
            $uploadErrors = [];

            foreach ($images as $image) {
                $upload = $this->uploadImage($image, $author, $token);

                if ($upload['urn'] === null) {
                    $uploadErrors[] = $upload['error'];

                    continue;
                }

                $imageUrns[] = $upload['urn'];
            }

            if ($uploadErrors !== []) {
                return PublishResult::failure(
                    error: __('posts.errors.image_upload', ['message' => implode(' | ', $uploadErrors)]),
                    request: ['endpoint' => 'rest/images', 'author' => $author],
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                );
            }

            $payload = [
                'author' => $author,
                'commentary' => (string) $post->caption,
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ];

            if (count($imageUrns) === 1) {
                $payload['content'] = ['media' => ['id' => $imageUrns[0]]];
            } elseif (count($imageUrns) > 1) {
                $payload['content'] = [
                    'multiImage' => [
                        'images' => array_map(fn (string $urn) => ['id' => $urn], $imageUrns),
                    ],
                ];
            }

            $response = Http::withHeaders($headers)
                ->timeout(60)
                ->post('https://api.linkedin.com/rest/posts', $payload);

            $body = $response->json() ?? [];
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            if (! $response->successful()) {
                return PublishResult::failure(
                    error: $this->errorFromResponse($body, $response->status()),
                    request: [
                        'endpoint' => 'rest/posts',
                        'author' => $author,
                        'images' => count($imageUrns),
                    ],
                    response: $body,
                    httpStatus: $response->status(),
                    durationMs: $duration,
                );
            }

            $externalId = $this->headerValue($response, 'x-restli-id') ?: ($body['id'] ?? '');

            if ($externalId === '') {
                return PublishResult::failure(
                    error: __('posts.errors.missing_post_id'),
                    request: ['endpoint' => 'rest/posts', 'author' => $author],
                    response: $body,
                    httpStatus: $response->status(),
                    durationMs: $duration,
                );
            }

            return PublishResult::success(
                externalId: (string) $externalId,
                request: [
                    'endpoint' => 'rest/posts',
                    'author' => $author,
                    'images' => count($imageUrns),
                ],
                response: $body,
                url: $this->publicUrl($account, (string) $externalId),
                httpStatus: $response->status(),
                durationMs: $duration,
            );
        } catch (ConnectionException $e) {
            return PublishResult::failure(
                error: __('posts.errors.connection', ['message' => $e->getMessage()]),
                request: ['endpoint' => 'rest/posts'],
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
        }
    }

    /**
     * Upload one image through LinkedIn's initialize + binary upload flow.
     *
     * @return array{urn: ?string, error: ?string}
     */
    private function uploadImage(PostMedia $media, string $author, string $token): array
    {
        $path = $this->mediaPath($media);

        if ($path === null) {
            return ['urn' => null, 'error' => __('posts.errors.media_missing', ['file' => $media->path])];
        }

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => $this->apiVersion(),
        ];

        $initialize = Http::withHeaders($headers)
            ->timeout(30)
            ->post('https://api.linkedin.com/rest/images?action=initializeUpload', [
                'initializeUploadRequest' => ['owner' => $author],
            ]);

        $uploadUrl = $initialize->json('value.uploadUrl');
        $imageUrn = $initialize->json('value.image');

        if (! $initialize->successful() || blank($uploadUrl) || blank($imageUrn)) {
            return [
                'urn' => null,
                'error' => $this->errorFromResponse($initialize->json() ?? [], $initialize->status()),
            ];
        }

        $upload = Http::withToken($token)
            ->timeout(120)
            ->withBody((string) file_get_contents($path), $media->mime_type ?: 'application/octet-stream')
            ->put($uploadUrl);

        if (! $upload->successful()) {
            return [
                'urn' => null,
                'error' => __('posts.errors.image_upload', ['message' => 'HTTP '.$upload->status()]),
            ];
        }

        return ['urn' => (string) $imageUrn, 'error' => null];
    }

    private function authorUrn(SocialAccount $account): string
    {
        return $account->provider === SocialProvider::LinkedInCompany
            ? 'urn:li:organization:'.$account->provider_account_id
            : 'urn:li:person:'.$account->provider_account_id;
    }

    private function publicUrl(SocialAccount $account, string $externalId): string
    {
        return $account->provider === SocialProvider::LinkedInCompany
            ? 'https://www.linkedin.com/company/'.$account->provider_account_id.'/posts/'
            : 'https://www.linkedin.com/feed/update/'.$externalId;
    }

    /**
     * LinkedIn returns the created post URN in the X-RestLi-Id header, whose
     * casing is not guaranteed.
     */
    private function headerValue(Response $response, string $name): string
    {
        foreach ($response->headers() as $header => $values) {
            if (strtolower($header) === strtolower($name)) {
                return is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
            }
        }

        return '';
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
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$token,
                'X-Restli-Protocol-Version' => '2.0.0',
                'LinkedIn-Version' => $this->apiVersion(),
            ])->timeout(20)->get(
                // Rest.li path variables must be URL encoded (urn:li:share:...).
                'https://api.linkedin.com/rest/socialActions/'.rawurlencode((string) $target->external_post_id),
            );

            $body = $response->json() ?? [];

            if ($response->successful()) {
                $metrics['reactions'] = (int) ($body['likesSummary']['totalLikes'] ?? 0);
                $metrics['comments'] = (int) ($body['commentsSummary']['totalFirstLevelComments'] ?? 0);
                $metrics['source'] = 'api';
            } else {
                $metrics['source'] = 'error';
                $metrics['error'] = $this->errorFromResponse($body, $response->status());
            }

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

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$account->token->access_token,
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => $this->apiVersion(),
        ])->timeout(30)->delete(
            'https://api.linkedin.com/rest/posts/'.rawurlencode((string) $target->external_post_id),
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
