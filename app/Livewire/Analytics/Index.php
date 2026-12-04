<?php

namespace App\Livewire\Analytics;

use App\Enums\PublishStatus;
use App\Models\PostAnalytics;
use App\Models\PostTarget;
use App\Services\Publishing\ProviderManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Analytics')]
class Index extends Component
{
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
                    'impressions' => $metrics['impressions'] ?? 0,
                    'reach' => $metrics['reach'] ?? 0,
                    'reactions' => $metrics['reactions'] ?? 0,
                    'comments' => $metrics['comments'] ?? 0,
                    'shares' => $metrics['shares'] ?? 0,
                    'clicks' => $metrics['clicks'] ?? null,
                    'source' => $metrics['source'] ?? 'api',
                    'fetched_at' => now(),
                    'meta' => array_filter([
                        'error' => $metrics['error'] ?? null,
                        'warning' => $metrics['warning'] ?? null,
                        'unavailable' => $metrics['unavailable'] ?? null,
                    ]) ?: null,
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

        $totals = [
            'impressions' => (int) $rows->sum(fn (PostTarget $target) => $target->analytics?->impressions ?? 0),
            'reach' => (int) $rows->sum(fn (PostTarget $target) => $target->analytics?->reach ?? 0),
            'reactions' => (int) $rows->sum(fn (PostTarget $target) => $target->analytics?->reactions ?? 0),
            'comments' => (int) $rows->sum(fn (PostTarget $target) => $target->analytics?->comments ?? 0),
            'shares' => (int) $rows->sum(fn (PostTarget $target) => $target->analytics?->shares ?? 0),
        ];

        $byAccount = $rows->groupBy('social_account_id')->map(function ($group) {
            return [
                'account' => $group->first()->socialAccount,
                'impressions' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->impressions ?? 0),
                'reactions' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->reactions ?? 0),
                'comments' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->comments ?? 0),
                'shares' => (int) $group->sum(fn (PostTarget $target) => $target->analytics?->shares ?? 0),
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
