<?php

namespace App\Livewire\Calendar;

use App\Enums\PostStatus;
use App\Models\Post;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Calendar')]
class Index extends Component
{
    public string $mode = 'month';

    public string $anchor = '';

    public ?int $accountId = null;

    public function mount(): void
    {
        $this->anchor = now()->toDateString();
    }

    public function setMode(string $mode): void
    {
        if (in_array($mode, ['month', 'week'], true)) {
            $this->mode = $mode;
        }
    }

    public function previous(): void
    {
        $anchor = Carbon::parse($this->anchor);

        $this->anchor = ($this->mode === 'month' ? $anchor->subMonthNoOverflow() : $anchor->subWeek())->toDateString();
    }

    public function next(): void
    {
        $anchor = Carbon::parse($this->anchor);

        $this->anchor = ($this->mode === 'month' ? $anchor->addMonthNoOverflow() : $anchor->addWeek())->toDateString();
    }

    public function today(): void
    {
        $this->anchor = now()->toDateString();
    }

    public function render()
    {
        $anchor = Carbon::parse($this->anchor);

        if ($this->mode === 'month') {
            $start = $anchor->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY);
            $end = $anchor->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        } else {
            $start = $anchor->copy()->startOfWeek(Carbon::SUNDAY);
            $end = $anchor->copy()->endOfWeek(Carbon::SATURDAY);
        }

        $posts = Post::query()
            ->ownedBy(auth()->user())
            ->with(['targets.socialAccount'])
            ->whereIn('status', [
                PostStatus::Scheduled,
                PostStatus::Publishing,
                PostStatus::Published,
                PostStatus::Partial,
            ])
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('scheduled_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
                    ->orWhereBetween('published_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
            })
            ->when($this->accountId, fn ($query) => $query->whereHas(
                'targets',
                fn ($target) => $target->where('social_account_id', $this->accountId),
            ))
            ->get();

        $events = $posts->map(function (Post $post) {
            $date = ($post->published_at ?? $post->scheduled_at)?->toDateString();

            return $date === null ? null : [
                'post' => $post,
                'date' => $date,
                'at' => $post->published_at ?? $post->scheduled_at,
                'published' => $post->published_at !== null,
            ];
        })->filter()->groupBy('date');

        $days = [];

        for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor->addDay()) {
            $days[] = [
                'date' => $cursor->copy(),
                'current' => $cursor->month === $anchor->month,
                'today' => $cursor->isToday(),
                'events' => $events->get($cursor->toDateString(), collect()),
            ];
        }

        return view('livewire.calendar.index', [
            'days' => $days,
            'monthAnchor' => $anchor,
            'accounts' => auth()->user()->socialAccounts()->orderBy('name')->get(),
            'scheduledCount' => $posts->where('status', PostStatus::Scheduled)->count(),
            'publishedCount' => $posts->whereIn('status', [PostStatus::Published, PostStatus::Partial])->count(),
        ]);
    }
}
