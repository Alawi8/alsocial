<?php

namespace App\Livewire;

use App\Enums\PostStatus;
use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Publishing\PublishingService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function retry(int $targetId): void
    {
        $target = PostTarget::query()
            ->whereHas('post', fn ($query) => $query->where('user_id', auth()->id()))
            ->findOrFail($targetId);

        if (! $target->canRetry()) {
            $this->dispatch('notify', message: __('dashboard.retry_unavailable'), type: 'error');

            return;
        }

        app(PublishingService::class)->retry($target);

        $this->dispatch('notify', message: __('dashboard.retry_queued'), type: 'success');
    }

    public function render()
    {
        $user = auth()->user();

        $accounts = $user->socialAccounts()->get();
        $posts = Post::query()->ownedBy($user);

        $stats = [
            'accounts' => $accounts->where('status', 'connected')->count(),
            'published' => (clone $posts)->where('status', PostStatus::Published)->count(),
            'scheduled' => (clone $posts)->where('status', PostStatus::Scheduled)->count(),
            'drafts' => (clone $posts)->where('status', PostStatus::Draft)->count(),
            'failed' => PostTarget::query()
                ->where('status', PublishStatus::Failed)
                ->whereHas('post', fn ($query) => $query->where('user_id', $user->id))
                ->count(),
        ];

        $upcoming = (clone $posts)
            ->with(['targets.socialAccount'])
            ->where('status', PostStatus::Scheduled)
            ->whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        $recent = (clone $posts)
            ->with(['targets.socialAccount'])
            ->latest()
            ->limit(5)
            ->get();

        $failing = PostTarget::query()
            ->where('status', PublishStatus::Failed)
            ->whereHas('post', fn ($query) => $query->where('user_id', $user->id))
            ->with(['socialAccount', 'post'])
            ->latest('last_attempted_at')
            ->limit(5)
            ->get();

        return view('livewire.dashboard', [
            'accounts' => $accounts,
            'stats' => $stats,
            'upcoming' => $upcoming,
            'recent' => $recent,
            'failing' => $failing,
        ]);
    }
}
