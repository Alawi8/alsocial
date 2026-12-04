<?php

namespace App\Livewire\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Import\PostImporter;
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

    /** @var array<int, int> */
    public array $selected = [];

    public bool $selectAll = false;

    public function updatedStatus(): void
    {
        $this->resetPage();
        $this->selected = [];
        $this->selectAll = false;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
        $this->selectAll = false;
    }

    public function updatedSelectAll(bool $value): void
    {
        $this->selected = $value
            ? $this->filteredPosts()->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];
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

        app(PublishingService::class)->retryFailed($post);

        $this->dispatch('notify', message: __('posts.index.retry_queued'), type: 'success');
    }

    public function deleteFromPlatforms(int $postId): void
    {
        $post = Post::query()->ownedBy(auth()->user())->findOrFail($postId);

        $result = app(PublishingService::class)->deletePostFromPlatforms($post);

        if ($result['failed'] === []) {
            $this->dispatch('notify', message: __('posts.index.remote_deleted', [
                'count' => $result['deleted'],
            ]), type: 'success');

            return;
        }

        $this->dispatch('notify', message: __('posts.index.remote_delete_partial', [
            'count' => $result['deleted'],
            'errors' => implode(' | ', $result['failed']),
        ]), type: 'error');
    }

    /**
     * Delete from the platform(s) first, then remove the local record.
     */
    public function delete(int $postId): void
    {
        $post = Post::query()->ownedBy(auth()->user())->with('media')->findOrFail($postId);

        $result = app(PublishingService::class)->deletePostFromPlatforms($post);

        if ($result['failed'] !== []) {
            $this->dispatch('notify', message: __('posts.index.delete_blocked', [
                'errors' => implode(' | ', $result['failed']),
            ]), type: 'error');

            return;
        }

        $this->purge($post);

        $this->selected = array_values(array_diff($this->selected, [$postId]));

        $this->dispatch('notify', message: __('posts.index.deleted_with_remote', [
            'count' => $result['deleted'],
        ]), type: 'success');
    }

    public function bulkDelete(): void
    {
        if ($this->selected === []) {
            $this->dispatch('notify', message: __('posts.index.select_first'), type: 'error');

            return;
        }

        $posts = Post::query()
            ->ownedBy(auth()->user())
            ->with(['media', 'targets.socialAccount.token'])
            ->whereIn('id', $this->selected)
            ->get();

        $deleted = 0;
        $remote = 0;
        $failed = [];

        foreach ($posts as $post) {
            $result = app(PublishingService::class)->deletePostFromPlatforms($post);

            if ($result['failed'] !== []) {
                $failed[] = ($post->caption ?: '#'.$post->id).': '.implode(', ', $result['failed']);

                continue;
            }

            $remote += $result['deleted'];
            $this->purge($post);
            $deleted++;
        }

        $this->selected = [];
        $this->selectAll = false;

        if ($failed === []) {
            $this->dispatch('notify', message: __('posts.index.bulk_deleted', [
                'count' => $deleted,
                'remote' => $remote,
            ]), type: 'success');

            return;
        }

        $this->dispatch('notify', message: __('posts.index.bulk_delete_partial', [
            'count' => $deleted,
            'errors' => implode(' | ', array_slice($failed, 0, 3)),
        ]), type: 'error');
    }

    public function import(PostImporter $importer): void
    {
        $summary = $importer->importAll(auth()->user());

        if ($summary['errors'] !== []) {
            $this->dispatch('notify', message: __('posts.import.partial', [
                'imported' => $summary['imported'],
                'errors' => implode(' | ', array_slice($summary['errors'], 0, 2)),
            ]), type: 'error');

            return;
        }

        $this->dispatch('notify', message: __('posts.import.done', [
            'imported' => $summary['imported'],
            'skipped' => $summary['skipped'],
        ]), type: 'success');
    }

    public function render()
    {
        $user = auth()->user();

        $posts = $this->filteredPosts()->with(['media', 'targets.socialAccount'])->paginate(8);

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

    private function purge(Post $post): void
    {
        foreach ($post->media as $media) {
            Storage::disk($media->disk)->delete($media->path);
        }

        Storage::disk('public')->deleteDirectory('posts/'.$post->id);

        $post->delete();
    }

    private function filteredPosts()
    {
        return auth()->user()->posts()
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '', fn ($query) => $query->where('caption', 'like', '%'.$this->search.'%'))
            ->latest();
    }
}
