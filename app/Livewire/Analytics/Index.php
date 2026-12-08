<?php

namespace App\Livewire\Analytics;

use App\Enums\PublishStatus;
use App\Models\PostAnalytics;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Services\Publishing\ProviderManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Analytics')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(Setting::bool('features.analytics', true), 404);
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

            $count++;
        }

        $this->dispatch('notify', message: __('analytics.synced', ['count' => $count]), type: 'success');
    }

    public function render()
    {
        $user = auth()->user();

        $rows = PostTarget::query()
            ->where('status', PublishStatus::Published)
            ->whereHas('post', fn ($query) => $query->where('user_id', $user->id))
            ->with(['socialAccount', 'analytics', 'post'])
            ->latest('published_at')
            ->limit(50)
            ->get();

        $sum = fn (string $key): int => (int) $rows->sum(
            fn (PostTarget $target) => (int) ($target->analytics?->{$key} ?? 0),
        );

        $sumMeta = fn (string $key): int => (int) $rows->sum(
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

        $byAccount = $rows->groupBy('social_account_id')->map(function ($group) {
            return [
                'account' => $group->first()->socialAccount,
                'impressions' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->impressions ?? 0),
                'reach' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->reach ?? 0),
                'reactions' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->reactions ?? 0),
                'comments' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->comments ?? 0),
                'shares' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->shares ?? 0),
                'clicks' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->clicks ?? 0),
                'video_views' => $group->sum(fn (PostTarget $target) => (int) data_get($target->analytics?->meta, 'video_views', 0)),
                'posts' => $group->count(),
            ];
        })->values();

        return view('livewire.analytics.index', [
            'rows' => $rows,
            'totals' => $totals,
            'byAccount' => $byAccount,
        ]);
    }
}
