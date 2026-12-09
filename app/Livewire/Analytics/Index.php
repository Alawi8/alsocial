<?php

namespace App\Livewire\Analytics;

use App\Enums\PublishStatus;
use App\Models\PostAnalytics;
use App\Models\PostAnalyticsSnapshot;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Services\Publishing\ProviderManager;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Analytics')]
class Index extends Component
{
    public int $days = 30;

    public function mount(): void
    {
        abort_unless(Setting::bool('features.analytics', true), 404);
    }

    public function setPeriod(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function sync(ProviderManager $providers): void
    {
        $targets = PostTarget::query()
            ->where('status', PublishStatus::Published)
            ->whereHas('post', fn ($query) => $query->where('user_id', auth()->id()))
            ->with(['socialAccount.token'])
            ->get();

        $count = 0;

        foreach ($targets as $target) {
            $provider = $providers->forAccount($target->socialAccount);
            $metrics = $provider->fetchMetrics($target);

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
                        'error' => $metrics['error'] ?? null,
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

            $count++;
        }

        $this->dispatch('notify', message: __('analytics.synced', ['count' => $count]), type: 'success');
    }

    public function render()
    {
        $user = auth()->user();
        $since = now()->subDays($this->days - 1)->startOfDay();

        $rows = PostTarget::query()
            ->where('status', PublishStatus::Published)
            ->whereHas('post', fn ($query) => $query->where('user_id', $user->id))
            ->with(['socialAccount', 'analytics', 'post'])
            ->latest('published_at')
            ->limit(500)
            ->get();

        $sum = fn (string $key, ?Collection $targets = null): int => (int) ($targets ?? $rows)->sum(
            fn (PostTarget $target) => (int) ($target->analytics?->{$key} ?? 0),
        );

        $sumMeta = fn (string $key, ?Collection $targets = null): int => (int) ($targets ?? $rows)->sum(
            fn (PostTarget $target) => (int) data_get($target->analytics?->meta, $key, 0),
        );

        $totals = [
            'impressions' => $sum('impressions'),
            'reach' => $sum('reach'),
            'reactions' => $sum('reactions'),
            'comments' => $sum('comments'),
            'shares' => $sum('shares'),
            'clicks' => $sum('clicks'),
            'video_views' => $sumMeta('video_views'),
        ];

        $engagement = $totals['reactions'] + $totals['comments'] + $totals['shares'];
        $base = $totals['impressions'] > 0 ? $totals['impressions'] : $totals['reach'];
        $totals['engagement_rate'] = $base > 0 ? round($engagement / $base * 100, 2) : 0.0;

        $series = $this->series($rows, $since);
        $previous = $this->previousTotals($rows, $since);

        $platforms = $rows->groupBy(fn (PostTarget $target) => $target->socialAccount?->provider->value ?? 'other')
            ->map(function (Collection $group, string $provider) {
                $a = $group->map(fn (PostTarget $target) => $target->analytics);
                $impressions = (int) $a->sum('impressions');
                $reactions = (int) $a->sum('reactions');
                $comments = (int) $a->sum('comments');
                $shares = (int) $a->sum('shares');
                $engagement = $reactions + $comments + $shares;

                return [
                    'provider' => $provider,
                    'posts' => $group->count(),
                    'impressions' => $impressions,
                    'reach' => (int) $a->sum('reach'),
                    'reactions' => $reactions,
                    'comments' => $comments,
                    'shares' => $shares,
                    'clicks' => (int) $a->sum('clicks'),
                    'video_views' => (int) $group->sum(fn (PostTarget $t) => (int) data_get($t->analytics?->meta, 'video_views', 0)),
                    'engagement' => $engagement,
                    'rate' => $impressions > 0 ? round($engagement / $impressions * 100, 2) : 0.0,
                ];
            })
            ->sortByDesc('engagement')
            ->values();

        $topPosts = $rows
            ->filter(fn (PostTarget $target) => $target->analytics !== null
                && ($target->analytics->reactions + $target->analytics->comments + $target->analytics->shares) > 0)
            ->sortByDesc(fn (PostTarget $target) => $target->analytics->reactions + $target->analytics->comments + $target->analytics->shares)
            ->take(8)
            ->values();

        $availability = $rows->groupBy(fn (PostTarget $target) => $target->socialAccount?->provider->value ?? 'other')
            ->map(function (Collection $group, string $provider) {
                $missing = $group->filter(fn (PostTarget $target) => in_array(
                    $target->analytics?->source,
                    ['error', 'unavailable'],
                    true,
                ) || in_array('impressions', (array) data_get($target->analytics?->meta, 'unavailable', []), true));

                return [
                    'provider' => $provider,
                    'total' => $group->count(),
                    'available' => $group->count() - $missing->count(),
                ];
            })
            ->values();

        return view('livewire.analytics.index', [
            'rows' => $rows,
            'totals' => $totals,
            'series' => $series,
            'previous' => $previous,
            'platforms' => $platforms,
            'topPosts' => $topPosts,
            'availability' => $availability,
        ]);
    }

    /**
     * @param  Collection<int, PostTarget>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function series(Collection $rows, CarbonInterface $since): array
    {
        $snapshots = PostAnalyticsSnapshot::query()
            ->whereIn('post_target_id', $rows->pluck('id'))
            ->where('captured_on', '>=', $since->toDateString())
            ->get()
            ->groupBy(fn (PostAnalyticsSnapshot $snapshot) => (string) $snapshot->captured_on);

        $days = [];

        for ($i = 0; $i < $this->days; $i++) {
            $date = $since->copy()->addDays($i);
            $day = $snapshots->get($date->toDateString()) ?? collect();

            $days[] = [
                'date' => $date->toDateString(),
                'label' => $date->translatedFormat('j M'),
                'impressions' => (int) $day->sum('impressions'),
                'reach' => (int) $day->sum('reach'),
                'engagement' => (int) $day->sum('reactions') + (int) $day->sum('comments') + (int) $day->sum('shares'),
                'clicks' => (int) $day->sum('clicks'),
                'video_views' => (int) $day->sum('video_views'),
            ];
        }

        return $days;
    }

    /**
     * @param  Collection<int, PostTarget>  $rows
     * @return array<string, int>
     */
    private function previousTotals(Collection $rows, CarbonInterface $since): array
    {
        $from = $since->copy()->subDays($this->days);
        $to = $since->copy()->subDay();

        $snapshots = PostAnalyticsSnapshot::query()
            ->whereIn('post_target_id', $rows->pluck('id'))
            ->whereBetween('captured_on', [$from->toDateString(), $to->toDateString()])
            ->get();

        return [
            'impressions' => (int) $snapshots->sum('impressions'),
            'reach' => (int) $snapshots->sum('reach'),
            'reactions' => (int) $snapshots->sum('reactions'),
            'comments' => (int) $snapshots->sum('comments'),
            'shares' => (int) $snapshots->sum('shares'),
            'clicks' => (int) $snapshots->sum('clicks'),
            'video_views' => (int) $snapshots->sum('video_views'),
        ];
    }
}
