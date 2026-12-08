<?php

namespace App\Services\Publishing\Providers;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\SocialAccount;
use App\Services\Publishing\Contracts\PublishingProvider;
use Illuminate\Support\Facades\Storage;

abstract class AbstractProvider implements PublishingProvider
{
    /**
     * @return array<int, string>
     */
    protected function validateBasics(Post $post, SocialAccount $account): array
    {
        $errors = [];

        if (! $account->isConnected()) {
            $errors[] = __('posts.validation.account_disconnected', ['account' => $account->name]);
        }

        if (blank($post->caption) && $post->media->isEmpty()) {
            $errors[] = __('posts.validation.empty_content');
        }

        $length = mb_strlen((string) $post->caption);
        $limit = $account->provider->maxCaptionLength();

        if ($length > $limit) {
            $errors[] = __('posts.validation.caption_too_long', [
                'account' => $account->name,
                'limit' => number_format($limit),
                'length' => number_format($length),
            ]);
        }

        if ($post->hasVideo() && ! $account->provider->supportsVideo()) {
            $errors[] = __('posts.validation.video_unsupported', ['account' => $account->name]);
        }

        return $errors;
    }

    /**
     * Returns "missing", "expired" or null when the stored token is usable.
     */
    protected function tokenIssue(SocialAccount $account): ?string
    {
        $token = $account->token;

        if ($token === null || blank($token->access_token)) {
            return 'missing';
        }

        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return 'expired';
        }

        return null;
    }

    protected function tokenError(string $issue, SocialAccount $account): string
    {
        return $issue === 'expired'
            ? __('posts.errors.token_expired', ['account' => $account->name])
            : __('posts.errors.missing_token', ['account' => $account->name]);
    }

    /**
     * Absolute path of a locally stored media file, or null when missing.
     */
    protected function mediaPath(PostMedia $media): ?string
    {
        $disk = Storage::disk($media->disk ?: 'public');

        if (! $disk->exists($media->path)) {
            return null;
        }

        return $disk->path($media->path);
    }

    /**
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, clicks?: int, source: string}
     */
    protected function emptyMetrics(): array
    {
        return [
            'impressions' => 0,
            'reach' => 0,
            'reactions' => 0,
            'comments' => 0,
            'shares' => 0,
            'clicks' => 0,
            'video_views' => 0,
            'engagement' => 0,
            'unavailable' => [],
            'errors' => [],
            'breakdown' => [],
            'url' => null,
            'source' => 'unavailable',
            'error' => null,
        ];
    }

    /**
     * Extract a readable error message from an API response.
     *
     * @param  array<string, mixed>  $body
     */
    protected function errorFromResponse(array $body, ?int $status = null): string
    {
        if (isset($body['error']['message'])) {
            return (string) $body['error']['message'];
        }

        if (isset($body['message'])) {
            return (string) $body['message'];
        }

        return __('posts.errors.api_error', ['status' => $status ?? '-']);
    }

    /**
     * Map a platform error message to a short, translatable reason code.
     */
    protected function classifyError(?string $message): string
    {
        $message = (string) $message;

        return match (true) {
            $message === '' => 'unknown',
            str_contains($message, 'pages_read_user_content') => 'missing_content_permission',
            str_contains($message, 'pages_read_engagement') => 'missing_engagement_permission',
            str_contains($message, 'valid insights metric') => 'deprecated_metric',
            str_contains($message, 'partnerApiSocialActions') => 'linkedin_partner_required',
            str_contains($message, 'Invalid OAuth access token') => 'token_invalid',
            str_contains($message, 'does not exist') => 'post_not_found',
            str_contains($message, 'Unsupported get request') => 'post_not_found',
            default => 'unknown',
        };
    }
}
