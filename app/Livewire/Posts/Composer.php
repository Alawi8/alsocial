<?php

namespace App\Livewire\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\SocialAccount;
use App\Services\Publishing\PublishingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Composer')]
class Composer extends Component
{
    use WithFileUploads;

    public ?Post $post = null;

    public string $caption = '';

    /** @var array<int, int> */
    public array $accountIds = [];

    public string $publishMode = 'now';

    public string $scheduledAt = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    /**
     * Platform specific fields (Pinterest board, YouTube title/privacy, TikTok privacy...).
     *
     * @var array<string, array<string, mixed>>
     */
    public array $platformOptions = [];

    public function mount(?Post $post = null): void
    {
        $this->platformOptions = array_merge([
            'pinterest' => ['board_id' => ''],
            'youtube' => ['title' => '', 'privacy' => 'public'],
            'tiktok' => ['privacy' => (string) config('services.tiktok.privacy_level', 'PUBLIC_TO_EVERYONE'), 'allow_comments' => true, 'allow_duet' => true, 'allow_stitch' => true],
        ], $this->platformOptions);

        if ($post !== null && $post->exists) {
            abort_unless($post->user_id === auth()->id(), 403);

            if (! $post->isEditable()) {
                $this->redirectRoute('posts.index');

                return;
            }

            $this->post = $post;
            $this->caption = (string) $post->caption;
            $this->platformOptions = (array) ($post->meta['platform_options'] ?? []);
            $this->accountIds = $post->targets()->pluck('social_account_id')->map(fn ($id) => (int) $id)->all();

            if ($post->scheduled_at !== null) {
                $this->publishMode = 'schedule';
                $this->scheduledAt = $post->scheduled_at
                    ->timezone(config('app.timezone'))
                    ->format('Y-m-d\TH:i');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'caption' => ['nullable', 'string', 'max:20000'],
            'accountIds' => ['required', 'array', 'min:1'],
            'accountIds.*' => ['integer'],
            'uploads' => ['array', 'max:10'],
            'uploads.*' => ['file', 'max:262144', 'mimes:jpg,jpeg,png,gif,webp,mp4,mov,webm,m4v'],
            'scheduledAt' => [$this->publishMode === 'schedule' ? 'required' : 'nullable', 'date'],
            'platformOptions.pinterest.board_id' => ['nullable', 'string'],
            'platformOptions.youtube.title' => ['nullable', 'string', 'max:95'],
            'platformOptions.youtube.privacy' => ['nullable', 'in:public,unlisted,private'],
            'platformOptions.tiktok.privacy' => ['nullable', 'in:PUBLIC_TO_EVERYONE,MUTUAL_FOLLOW_FRIENDS,SELF_ONLY'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'accountIds.required' => __('posts.validation.no_accounts'),
            'accountIds.min' => __('posts.validation.no_accounts'),
            'uploads.*.max' => __('posts.composer.upload_failed'),
            'uploads.*.mimes' => __('posts.composer.upload_failed'),
        ];
    }

    public function updatedUploads(): void
    {
        $this->validateOnly('uploads.*');
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function removeMedia(int $mediaId): void
    {
        $media = PostMedia::query()
            ->whereHas('post', fn ($query) => $query->where('user_id', auth()->id()))
            ->findOrFail($mediaId);

        Storage::disk($media->disk)->delete($media->path);
        $media->delete();

        $this->dispatch('notify', message: __('posts.composer.media_removed'), type: 'success');
    }

    public function saveDraft(): void
    {
        $this->validate();

        if (blank($this->caption) && empty($this->uploads) && ($this->post?->media->isEmpty() ?? true)) {
            $this->addError('caption', __('posts.validation.empty_content'));

            return;
        }

        $post = $this->persist();

        app(PublishingService::class)->syncTargets($post, $this->accountIds);

        $post->update(['status' => PostStatus::Draft, 'scheduled_at' => null]);

        $this->post = $post->fresh();
        $this->uploads = [];

        $this->dispatch('notify', message: __('posts.composer.draft_saved'), type: 'success');
    }

    public function publishNow(): void
    {
        $this->validate();

        $post = $this->persist();
        $publishing = app(PublishingService::class);

        $errors = $publishing->validate($post, $this->accountIds);

        if ($errors !== []) {
            foreach ($errors as $message) {
                $this->addError('publish', $message);
            }

            return;
        }

        $publishing->syncTargets($post, $this->accountIds);
        $count = $publishing->publishNow($post);

        $this->dispatch('notify', message: __('posts.composer.published_queued', ['count' => $count]), type: 'success');

        $this->redirectRoute('posts.index');
    }

    public function schedule(): void
    {
        $this->validate();

        $when = Carbon::parse($this->scheduledAt, config('app.timezone'));

        if ($when->isPast()) {
            $this->addError('scheduledAt', __('posts.validation.schedule_in_past'));

            return;
        }

        $post = $this->persist();
        $publishing = app(PublishingService::class);

        $errors = $publishing->validate($post, $this->accountIds);

        if ($errors !== []) {
            foreach ($errors as $message) {
                $this->addError('publish', $message);
            }

            return;
        }

        $publishing->syncTargets($post, $this->accountIds);
        $publishing->schedule($post, $when);

        $this->dispatch('notify', message: __('posts.composer.scheduled_queued', [
            'date' => $when->translatedFormat('j M Y — H:i'),
        ]), type: 'success');

        $this->redirectRoute('posts.index');
    }

    #[Computed]
    public function accounts()
    {
        return auth()->user()
            ->socialAccounts()
            ->where('status', 'connected')
            ->orderBy('provider')
            ->get();
    }

    #[Computed]
    public function selectedAccounts()
    {
        return $this->accounts->whereIn('id', $this->accountIds)->values();
    }

    /**
     * Providers selected by the user (one entry per platform).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function selectedProviders(): array
    {
        return $this->selectedAccounts
            ->map(fn (SocialAccount $account) => $account->provider->value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Boards available for the selected Pinterest account.
     *
     * @return array<int, array{id: string, name: string}>
     */
    #[Computed]
    public function pinterestBoards(): array
    {
        $account = $this->selectedAccounts->first(
            fn (SocialAccount $candidate) => $candidate->provider->value === 'pinterest',
        );

        return $account === null ? [] : (array) data_get($account->meta, 'boards', []);
    }

    #[Computed]
    public function captionLimit(): int
    {
        if ($this->selectedAccounts->isEmpty()) {
            return 63206;
        }

        return $this->selectedAccounts->min(fn (SocialAccount $account) => $account->provider->maxCaptionLength());
    }

    public function render()
    {
        return view('livewire.posts.composer', [
            'existingMedia' => $this->post?->media()->get() ?? collect(),
            'timezone' => config('app.timezone'),
        ]);
    }

    private function persist(): Post
    {
        $post = $this->post ?? new Post;

        $post->fill([
            'caption' => $this->caption,
            'timezone' => config('app.timezone'),
            'meta' => array_merge($post->meta ?? [], ['platform_options' => $this->platformOptions]),
        ]);

        $post->user_id = auth()->id();
        $post->save();

        $this->post = $post;

        $this->persistUploads($post);

        $post->load('media');

        return $post;
    }

    private function persistUploads(Post $post): void
    {
        $sort = (int) $post->media()->max('sort_order');

        foreach ($this->uploads as $upload) {
            $type = Str::startsWith((string) $upload->getMimeType(), 'video') ? 'video' : 'image';
            $path = $upload->store('posts/'.$post->id, 'public');

            $post->media()->create([
                'disk' => 'public',
                'path' => $path,
                'type' => $type,
                'mime_type' => $upload->getMimeType(),
                'size' => $upload->getSize(),
                'sort_order' => ++$sort,
            ]);
        }
    }
}
