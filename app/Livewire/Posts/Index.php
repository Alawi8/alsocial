<?php

namespace App\Livewire\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Publishing\PublishingService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Posts')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $search = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function retry(int $targetId): void
    {
        $target = PostTarget::query()
            ->whereHas('post', fn ($query) => $query->where('user_id', auth()->id()))
            ->findOrFail($targetId);

        if (! $target->canRetry()) {
            $this->dispatch('notify', message: __('posts.index.cannot_retry'), type: 'error');

            return;
        }

        app(PublishingService::class)->retry($target);

        $this->dispatch('notify', message: __('posts.index.retry_queued'), type: 'success');
    }

    public function retryAll(int $postId): void
    {
        $post = Post::query()->ownedBy(auth()->user())->findOrFail($postId);

        $count = app(PublishingService::class)->retryFailed($post);

        $this->dispatch('notify', message: trans_choice('posts.index.retry_queued', $count), type: 'success');
    }

    public function delete(int $postId): void
    {
        $post = Post::query()->ownedBy(auth()->user())->with('media')->findOrFail($postId);

        foreach ($post->media as $media) {
            Storage::disk($media->disk)->delete($media->path);
        }

        Storage::disk('public')->deleteDirectory('posts/'.$post->id);

        $post->delete();

        $this->dispatch('notify', message: __('posts.index.deleted'), type: 'success');
    }

    public function render()
    {
        $user = auth()->user();

        $posts = $user->posts()
            ->with(['media', 'targets.socialAccount'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '', fn ($query) => $query->where('caption', 'like', '%'.$this->search.'%'))
            ->latest()
            ->paginate(8);

        $counts = [
            'all' => $user->posts()->count(),
            'draft' => $user->posts()->where('status', PostStatus::Draft)->count(),
            'scheduled' => $user->posts()->where('status', PostStatus::Scheduled)->count(),
            'published' => $user->posts()->where('status', PostStatus::Published)->count(),
            'failed' => $user->posts()->whereIn('status', [PostStatus::Failed, PostStatus::Partial])->count(),
        ];

        return view('livewire.posts.index', [
            'posts' => $posts,
            'counts' => $counts,
            'statuses' => PostStatus::cases(),
        ]);
    }
}
