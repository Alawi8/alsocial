<?php

namespace App\Jobs;

use App\Enums\PublishStatus;
use App\Models\PostTarget;
use App\Models\PublishingLog;
use App\Services\Publishing\ProviderManager;
use App\Services\Publishing\Support\PublishResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Publishes one post to one social account.
 *
 * A dedicated job per target keeps a failure isolated: it can be retried
 * without affecting the other accounts of the same post.
 */
class PublishPostTarget implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $targetId) {}

    public function handle(ProviderManager $providers): void
    {
        $target = PostTarget::with(['post.media', 'socialAccount.token'])->find($this->targetId);

        if (! $target || $target->status === PublishStatus::Published) {
            return;
        }

        if ($target->attempts >= PostTarget::MAX_ATTEMPTS) {
            $target->update([
                'status' => PublishStatus::Failed,
                'error_message' => __('posts.errors.max_attempts'),
            ]);

            $target->post->refreshStatus();

            return;
        }

        $target->update([
            'status' => PublishStatus::Processing,
            'attempts' => $target->attempts + 1,
            'last_attempted_at' => now(),
        ]);

        try {
            $provider = $providers->forAccount($target->socialAccount);
            $result = $provider->publish($target->post, $target->socialAccount);
        } catch (\Throwable $e) {
            Log::error('Publishing provider crashed', [
                'target_id' => $target->id,
                'provider' => $target->socialAccount->provider->value,
                'message' => $e->getMessage(),
            ]);

            $result = PublishResult::failure(
                error: $e->getMessage(),
                request: ['exception' => $e::class],
            );
        }

        PublishingLog::create([
            'post_target_id' => $target->id,
            'attempt' => $target->attempts,
            'status' => $result->ok ? PublishStatus::Published : PublishStatus::Failed,
            'http_status' => $result->httpStatus,
            'duration_ms' => $result->durationMs,
            'request_payload' => $result->request,
            'response_payload' => $result->response,
            'error_message' => $result->error,
        ]);

        if ($result->ok) {
            $target->update([
                'status' => PublishStatus::Published,
                'external_post_id' => $result->externalId,
                'external_url' => $result->url,
                'error_message' => null,
                'published_at' => now(),
                'meta' => array_merge($target->meta ?? [], [
                    'simulated' => $result->simulated,
                    'last_response' => $result->response,
                ]),
            ]);

            $target->post->refreshStatus();

            activity('publishing')
                ->performedOn($target->post)
                ->withProperties([
                    'target_id' => $target->id,
                    'account' => $target->socialAccount->name,
                    'external_id' => $result->externalId,
                ])
                ->log('post-published');

            return;
        }

        $target->update([
            'status' => PublishStatus::Failed,
            'error_message' => $result->error,
        ]);

        $target->post->refreshStatus();

        if ($target->attempts < PostTarget::MAX_ATTEMPTS) {
            $target->update(['status' => PublishStatus::Pending]);

            // Re-dispatch with a backoff instead of releasing the job, so the
            // retry works identically on sync and database queues.
            self::dispatch($target->id)->delay(now()->addSeconds(30 * $target->attempts));
        } else {
            activity('publishing')
                ->performedOn($target->post)
                ->withProperties([
                    'target_id' => $target->id,
                    'account' => $target->socialAccount->name,
                    'error' => $result->error,
                ])
                ->log('post-publish-failed');
        }
    }
}
