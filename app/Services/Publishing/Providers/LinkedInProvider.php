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
            $video = $post->media->firstWhere('type', 'video');
            $videoUrn = null;
            $images = $video === null ? $post->media->where('type', 'image')->values() : collect();
            $imageUrns = [];
            $uploadErrors = [];

            if ($video !== null) {
                $upload = $this->uploadVideo($video, $author, $token, $headers);

                if ($upload['urn'] === null) {
                    return PublishResult::failure(
                        error: __('posts.errors.video_upload', ['message' => (string) $upload['error']]),
                        request: ['endpoint' => 'rest/videos', 'author' => $author],
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                }

                $videoUrn = $upload['urn'];
            }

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

            if ($videoUrn !== null) {
                $payload['content'] = ['media' => ['id' => $videoUrn]];
            } elseif (count($imageUrns) === 1) {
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
     * Upload a video using LinkedIn's initialize → chunk upload → finalize flow.
     *
     * @param  array<string, string>  $headers
     * @return array{urn: ?string, error: ?string}
     */
    private function uploadVideo(PostMedia $media, string $author, string $token, array $headers): array
    {
        $path = $this->mediaPath($media);

        if ($path === null) {
            return ['urn' => null, 'error' => __('posts.errors.media_missing', ['file' => $media->path])];
        }

        $size = (int) filesize($path);

        $init = Http::withHeaders($headers)
            ->timeout(60)
            ->post('https://api.linkedin.com/rest/videos?action=initializeUpload', [
                'initializeUploadRequest' => [
                    'owner' => $author,
                    'fileSizeBytes' => $size,
                    'uploadCaptions' => false,
                    'uploadThumbnail' => false,
                ],
            ]);

        $videoUrn = $init->json('value.video');
        $instructions = $init->json('value.uploadInstructions', []);
        $uploadToken = (string) ($init->json('value.uploadToken') ?? '');

        if (! $init->successful() || blank($videoUrn) || $instructions === []) {
            return [
                'urn' => null,
                'error' => $this->errorFromResponse($init->json() ?? [], $init->status()),
            ];
        }

        $uploadedPartIds = [];

        foreach ($instructions as $index => $instruction) {
            $first = (int) ($instruction['firstByte'] ?? 0);
            $last = (int) ($instruction['lastByte'] ?? ($size - 1));
            $chunk = file_get_contents($path, false, null, $first, max($last - $first + 1, 1));

            $upload = Http::withHeaders([
                'Authorization' => 'Bearer '.$token,
                'Content-Type' => 'application/octet-stream',
            ])->timeout(600)->withBody((string) $chunk, 'application/octet-stream')->put($instruction['uploadUrl']);

            if (! $upload->successful()) {
                return ['urn' => null, 'error' => __('posts.errors.image_upload', ['message' => 'HTTP '.$upload->status()])];
            }

            $etag = $upload->header('ETag');
            $uploadedPartIds[] = $etag !== null ? trim($etag, '"') : (string) $index;
        }

        $finalize = Http::withHeaders($headers)
            ->timeout(60)
            ->post('https://api.linkedin.com/rest/videos?action=finalizeUpload', [
                'finalizeUploadRequest' => [
                    'video' => $videoUrn,
                    'uploadToken' => $uploadToken,
                    'uploadedPartIds' => $uploadedPartIds,
                ],
            ]);

        if (! $finalize->successful()) {
            return [
                'urn' => null,
                'error' => $this->errorFromResponse($finalize->json() ?? [], $finalize->status()),
            ];
        }

        $this->waitForVideo((string) $videoUrn, $headers);

        return ['urn' => (string) $videoUrn, 'error' => null];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function waitForVideo(string $videoUrn, array $headers): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $response = Http::withHeaders($headers)
                ->timeout(20)
                ->get('https://api.linkedin.com/rest/videos/'.rawurlencode($videoUrn));

            $status = $response->json('status');

            if (in_array($status, ['AVAILABLE', 'PROCESSING_FAILED'], true)) {
                return;
            }

            sleep(3);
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
     * LinkedIn analytics: organization posts use the share statistics endpoint,
     * member posts use socialActions (partner gated).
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

        $account = $target->socialAccount;
        $token = $account?->token?->access_token;

        if (blank($token)) {
            $metrics['unavailable'] = ['all'];

            return $metrics;
        }

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => $this->apiVersion(),
        ];

        try {
            if ($account->provider === SocialProvider::LinkedInCompany) {
                $organization = 'urn:li:organization:'.$account->provider_account_id;
                $share = (string) $target->external_post_id;

                $response = Http::withHeaders($headers)->timeout(20)->get(
                    'https://api.linkedin.com/rest/organizationalEntityShareStatistics',
                    [
                        'q' => 'organizationalEntity',
                        'organizationalEntity' => $organization,
                        'shares' => 'List('.$share.')',
                    ],
                );

                $body = $response->json() ?? [];

                if (! $response->successful()) {
                    $message = $this->errorFromResponse($body, $response->status());

                    return array_merge($metrics, [
                        'source' => 'error',
                        'error' => $message,
                        'unavailable' => ['impressions', 'reach', 'reactions', 'comments', 'shares', 'clicks', 'engagement'],
                        'reasons' => ['all' => $this->classifyError($message)],
                    ]);
                }

                $stats = (array) data_get($body, 'elements.0.totalShareStatistics', []);

                return array_merge($metrics, [
                    'impressions' => (int) ($stats['impressionCount'] ?? 0),
                    'reach' => (int) ($stats['uniqueImpressionsCount'] ?? 0),
                    'reactions' => (int) ($stats['likeCount'] ?? 0),
                    'comments' => (int) ($stats['commentCount'] ?? 0),
                    'shares' => (int) ($stats['shareCount'] ?? 0),
                    'clicks' => (int) ($stats['clickCount'] ?? 0),
                    'engagement' => round((float) ($stats['engagement'] ?? 0), 2),
                    'source' => 'api',
                ]);
            }

            $response = Http::withHeaders($headers)->timeout(20)->get(
                // Rest.li path variables must be URL encoded (urn:li:share:...).
                'https://api.linkedin.com/rest/socialActions/'.rawurlencode((string) $target->external_post_id),
            );

            $body = $response->json() ?? [];

            if (! $response->successful()) {
                $message = $this->errorFromResponse($body, $response->status());
                $reason = $this->classifyError($message);

                return array_merge($metrics, [
                    'source' => 'error',
                    'error' => __('analytics.reasons.'.$reason),
                    'unavailable' => ['impressions', 'reach', 'reactions', 'comments', 'shares', 'clicks', 'engagement'],
                    'reasons' => ['all' => $reason],
                ]);
            }

            return array_merge($metrics, [
                'reactions' => (int) ($body['likesSummary']['totalLikes'] ?? 0),
                'comments' => (int) ($body['commentsSummary']['totalFirstLevelComments'] ?? 0),
                'source' => 'partial',
                'unavailable' => ['impressions', 'reach', 'shares', 'clicks', 'engagement'],
                'error' => __('analytics.member_metrics_limited'),
                'reasons' => [
                    'impressions' => 'linkedin_partner_required',
                    'reach' => 'linkedin_partner_required',
                    'shares' => 'linkedin_partner_required',
                    'clicks' => 'linkedin_partner_required',
                    'engagement' => 'linkedin_partner_required',
                ],
            ]);
        } catch (ConnectionException $e) {
            return array_merge($this->emptyMetrics(), [
                'source' => 'error',
                'error' => __('posts.errors.connection', ['message' => $e->getMessage()]),
                'unavailable' => ['all'],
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
