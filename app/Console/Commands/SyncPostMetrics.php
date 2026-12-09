<?php

namespace App\Console\Commands;

use App\Enums\PublishStatus;
use App\Models\PostAnalytics;
use App\Models\PostAnalyticsSnapshot;
use App\Models\PostTarget;
use App\Services\Publishing\ProviderManager;
use Illuminate\Console\Command;

/**
 * Pulls the official metrics for every published target straight from the
 * platform APIs. Nothing is calculated locally: the numbers are whatever
 * Facebook or LinkedIn reports through their insights endpoints.
 */
class SyncPostMetrics extends Command
{
    protected $signature = 'posts:sync-metrics
        {--limit=100 : Maximum number of published targets to refresh}
        {--post= : Only sync targets of this post id}
        {--target= : Only sync this target id}';

    protected $description = 'Refresh post analytics from the platform APIs';

    public function handle(ProviderManager $providers): int
    {
        $targets = PostTarget::query()
            ->where('status', PublishStatus::Published)
            ->whereNotNull('external_post_id')
            ->with(['socialAccount.token', 'post'])
            ->when($this->option('post'), fn ($q) => $q->where('post_id', (int) $this->option('post')))
            ->when($this->option('target'), fn ($q) => $q->whereKey((int) $this->option('target')))
            ->latest('published_at')
            ->limit((int) $this->option('limit'))
            ->get();

        $synced = 0;
        $failed = 0;

        foreach ($targets as $target) {
            $provider = $providers->forAccount($target->socialAccount);
            $metrics = $provider->fetchMetrics($target);

            PostAnalyticsSnapshot::updateOrCreate(
                ['post_target_id' => $target->id, 'captured_on' => now()->toDateString()],
                [
                    'impressions' => (int) ($metrics['impressions'] ?? 0),
                    'reach' => (int) ($metrics['reach'] ?? 0),
                    'reactions' => (int) ($metrics['reactions'] ?? 0),
                    'comments' => (int) ($metrics['comments'] ?? 0),
                    'shares' => (int) ($metrics['shares'] ?? 0),
                    'clicks' => (int) ($metrics['clicks'] ?? 0),
                    'video_views' => (int) ($metrics['video_views'] ?? 0),
                ],
            );

            $error = $metrics['error'] ?? null;

            PostAnalytics::updateOrCreate(
                ['post_target_id' => $target->id],
                [
                    'impressions' => (int) ($metrics['impressions'] ?? 0),
                    'reach' => (int) ($metrics['reach'] ?? 0),
                    'reactions' => (int) ($metrics['reactions'] ?? 0),
                    'comments' => (int) ($metrics['comments'] ?? 0),
                    'shares' => (int) ($metrics['shares'] ?? 0),
                    'clicks' => (int) ($metrics['clicks'] ?? 0),
                    'source' => $metrics['source'] ?? 'unavailable',
                    'fetched_at' => now(),
                    'meta' => array_filter([
                        'error' => $error,
                        'unavailable' => $metrics['unavailable'] ?? null,
                        'errors' => $metrics['errors'] ?? null,
                        'reasons' => $metrics['reasons'] ?? null,
                        'video_views' => $metrics['video_views'] ?? 0,
                        'engagement' => $metrics['engagement'] ?? 0,
                        'breakdown' => $metrics['breakdown'] ?? null,
                        'url' => $metrics['url'] ?? null,
                    ], fn ($value) => $value !== null && $value !== []),
                ],
            );

            $error ? $failed++ : $synced++;
        }

        $this->info("Synced {$synced} target(s), {$failed} returned no data.");

        return self::SUCCESS;
    }
}
