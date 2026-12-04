<?php

namespace App\Services\Publishing\Contracts;

use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Services\Publishing\Support\PublishResult;

/**
 * Every social platform integration implements this contract so the
 * publishing pipeline stays platform agnostic.
 */
interface PublishingProvider
{
    /**
     * Unique key used by the ProviderManager (e.g. "facebook", "linkedin").
     */
    public function driver(): string;

    public function supports(SocialProvider $provider): bool;

    /**
     * Validate the post for the given account.
     *
     * @return array<int, string> Translated validation error messages.
     */
    public function validate(Post $post, SocialAccount $account): array;

    /**
     * Publish the post to the given account right now.
     */
    public function publish(Post $post, SocialAccount $account): PublishResult;

    /**
     * Fetch the official metrics available for a published target.
     *
     * @return array{impressions: int, reach: int, reactions: int, comments: int, shares: int, clicks?: int, source: string}
     */
    public function fetchMetrics(PostTarget $target): array;

    /**
     * Delete the published post from the platform itself.
     *
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deletePost(PostTarget $target): array;
}
