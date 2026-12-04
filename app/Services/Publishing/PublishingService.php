<?php

namespace App\Services\Publishing;

use App\Enums\PostStatus;
use App\Enums\PublishStatus;
use App\Jobs\PublishPostTarget;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\PublishingLog;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Central entry point for creating targets, validating content and
 * dispatching the independent publishing jobs.
 */
class PublishingService
{
    public function __construct(private readonly ProviderManager $providers) {}

    /**
     * Validate the post against every selected account.
     *
     * @param  array<int, int>  $accountIds
     * @return array<int, string> Flat list of error messages.
     */
    public function validate(Post $post, array $accountIds): array
    {
        $accounts = $this->accountsFor($post->user, $accountIds);
        $post->loadMissing('media');

        $errors = [];

        if ($accounts->isEmpty()) {
            $errors[] = __('posts.validation.no_accounts');
        }

        foreach ($accounts as $account) {
            $provider = $this->providers->forAccount($account);
            $errors = array_merge($errors, $provider->validate($post, $account));
        }

        return array_values(array_unique($errors));
    }

    /**
     * Create or remove targets so they match the selected accounts.
     *
     * @param  array<int, int>  $accountIds
     */
    public function syncTargets(Post $post, array $accountIds): void
    {
        $post->loadMissing('targets');

        $post->targets
            ->whereNotIn('social_account_id', $accountIds)
            ->each(function (PostTarget $target): void {
                if ($target->status !== PublishStatus::Published) {
                    $target->delete();
                }
            });

        $existing = $post->targets()->pluck('social_account_id')->all();

        foreach (array_diff($accountIds, $existing) as $accountId) {
            $post->targets()->create([
                'social_account_id' => $accountId,
                'status' => PublishStatus::Pending,
            ]);
        }
    }

    /**
     * Publish the post immediately to all of its targets.
     */
    public function publishNow(Post $post): int
    {
        $post->update([
            'status' => PostStatus::Publishing,
            'scheduled_at' => null,
            'published_at' => null,
        ]);

        $targets = $post->targets()->get();

        $targets->each(function (PostTarget $target): void {
            $target->update([
                'status' => PublishStatus::Pending,
                'attempts' => 0,
                'error_message' => null,
            ]);

            PublishPostTarget::dispatch($target->id);
        });

        return $targets->count();
    }

    /**
     * Schedule the post for a future date/time.
     */
    public function schedule(Post $post, CarbonInterface $when): void
    {
        $post->update([
            'status' => PostStatus::Scheduled,
            'scheduled_at' => $when,
            'published_at' => null,
        ]);
    }

    /**
     * Dispatch jobs for every scheduled post that is due.
     */
    public function dispatchDuePosts(): int
    {
        $due = Post::query()->dueForPublishing()->get();
        $count = 0;

        foreach ($due as $post) {
            DB::transaction(function () use ($post): void {
                $post->update(['status' => PostStatus::Publishing]);

                $post->targets()->get()->each(function (PostTarget $target): void {
                    $target->update([
                        'status' => PublishStatus::Pending,
                        'error_message' => null,
                    ]);

                    PublishPostTarget::dispatch($target->id);
                });
            });

            $count++;
        }

        return $count;
    }

    /**
     * Retry a single failed target.
     */
    public function retry(PostTarget $target): void
    {
        if (! $target->canRetry()) {
            return;
        }

        $target->update([
            'status' => PublishStatus::Pending,
            'error_message' => null,
        ]);

        $target->post->update(['status' => PostStatus::Publishing]);

        PublishPostTarget::dispatch($target->id);
    }

    /**
     * Retry every failed target of a post.
     */
    public function retryFailed(Post $post): int
    {
        $targets = $post->targets()->failed()->get();
        $count = 0;

        foreach ($targets as $target) {
            if (! $target->canRetry()) {
                continue;
            }

            $this->retry($target);
            $count++;
        }

        return $count;
    }

    /**
     * Delete the published post from the platform itself.
     *
     * @return array{ok: bool, http: int|null, error: string|null, response: array<string, mixed>}
     */
    public function deleteFromPlatform(PostTarget $target): array
    {
        if (blank($target->external_post_id)) {
            return ['ok' => false, 'http' => null, 'error' => __('posts.errors.missing_post_id'), 'response' => []];
        }

        $provider = $this->providers->forAccount($target->socialAccount);
        $result = $provider->deletePost($target);

        PublishingLog::create([
            'post_target_id' => $target->id,
            'attempt' => 1,
            'status' => $result['ok'] ? PublishStatus::Published : PublishStatus::Failed,
            'http_status' => $result['http'],
            'request_payload' => ['action' => 'delete', 'external_id' => $target->external_post_id],
            'response_payload' => $result['response'],
            'error_message' => $result['error'],
        ]);

        if ($result['ok']) {
            $meta = $target->meta ?? [];
            $meta['deleted_remotely_at'] = now()->toIso8601String();

            $target->update(['meta' => $meta]);
        }

        return $result;
    }

    /**
     * Delete every published target of a post from its platform.
     *
     * @return array{deleted: int, failed: array<int, string>}
     */
    public function deletePostFromPlatforms(Post $post): array
    {
        $deleted = 0;
        $failed = [];

        $post->loadMissing('targets.socialAccount.token');

        foreach ($post->targets as $target) {
            if (blank($target->external_post_id)) {
                continue;
            }

            if (($target->meta['deleted_remotely_at'] ?? null) !== null) {
                continue;
            }

            $result = $this->deleteFromPlatform($target);

            if ($result['ok']) {
                $deleted++;
            } else {
                $failed[] = ($target->socialAccount?->name ?? '—').': '.$result['error'];
            }
        }

        return ['deleted' => $deleted, 'failed' => $failed];
    }

    /**
     * @param  array<int, int>  $accountIds
     * @return Collection<int, SocialAccount>
     */
    private function accountsFor(User $user, array $accountIds): Collection
    {
        return $user->socialAccounts()
            ->whereIn('id', $accountIds)
            ->get();
    }
}
