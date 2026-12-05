<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-semibold text-slate-900">
            {{ $post?->exists ? __('posts.composer.edit_title') : __('posts.composer.new_title') }}
        </h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('posts.composer.subtitle') }}</p>
    </header>

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <p class="font-semibold">{{ __('posts.composer.validation_failed') }}</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form wire:submit="publishNow" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">

            {{-- Accounts --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.accounts_section') }}</h2>
                        <p class="text-xs text-slate-500">{{ __('posts.composer.select_accounts') }}</p>
                    </div>
                    @if ($this->accounts->isNotEmpty())
                        <span class="text-xs font-medium text-slate-500">{{ __('posts.composer.selected', ['count' => count($accountIds)]) }}</span>
                    @endif
                </div>

                @if ($this->accounts->isEmpty())
                    <div class="mt-4 rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center">
                        <p class="text-sm text-slate-600">{{ __('posts.composer.no_accounts') }}</p>
                        <a href="{{ route('accounts.index') }}" class="mt-2 inline-block text-sm font-semibold text-violet-700 hover:underline">
                            {{ __('posts.composer.connect_first') }}
                        </a>
                    </div>
                @else
                    <div class="mt-4 grid gap-2 sm:grid-cols-2">
                        @foreach ($this->accounts as $account)
                            @php $selected = in_array($account->id, $accountIds); @endphp
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 transition {{ $selected ? 'border-violet-500 bg-violet-50/60 ring-1 ring-violet-200' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                            >
                                <input type="checkbox" wire:model.live="accountIds" value="{{ $account->id }}" class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-slate-600 ring-1 ring-slate-200">
                                    {{ $account->initials() }}
                                </span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-slate-900">{{ $account->name }}</span>
                                    <span class="block truncate text-[11px] text-slate-500">{{ $account->provider->label() }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Caption --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.caption') }}</h2>
                    <span dir="ltr" class="text-xs font-medium {{ mb_strlen($caption) > $this->captionLimit ? 'text-rose-600' : 'text-slate-400' }}">
                        {{ __('posts.composer.chars', ['count' => mb_strlen($caption), 'limit' => number_format($this->captionLimit)]) }}
                    </span>
                </div>

                <textarea
                    wire:model.live.debounce.400ms="caption"
                    rows="6"
                    placeholder="{{ __('posts.composer.caption_placeholder') }}"
                    class="mt-3 w-full resize-y rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm leading-relaxed outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
                ></textarea>
                @error('caption')
                    <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </section>

            {{-- Media --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.media') }}</h2>

                @if ($existingMedia->isNotEmpty())
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($existingMedia as $media)
                            <div class="group relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                @if ($media->isImage())
                                    <img src="{{ $media->url() }}" alt="" class="h-24 w-full object-cover">
                                @else
                                    <div class="grid h-24 w-full place-items-center bg-slate-900 text-xs font-medium text-white">{{ __('common.video') }}</div>
                                @endif
                                <button
                                    type="button"
                                    wire:click="removeMedia({{ $media->id }})"
                                    class="absolute end-1 top-1 rounded-full bg-slate-900/80 p-1 text-white opacity-0 transition group-hover:opacity-100"
                                    title="{{ __('common.remove') }}"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (count($uploads) > 0)
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($uploads as $index => $upload)
                            <div class="group relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                @if (str_starts_with((string) $upload->getMimeType(), 'image'))
                                    <img src="{{ $upload->temporaryUrl() }}" alt="" class="h-24 w-full object-cover">
                                @else
                                    <div class="grid h-24 w-full place-items-center bg-slate-900 text-xs font-medium text-white">{{ __('common.video') }}</div>
                                @endif
                                <button
                                    type="button"
                                    wire:click="removeUpload({{ $index }})"
                                    class="absolute end-1 top-1 rounded-full bg-slate-900/80 p-1 text-white opacity-0 transition group-hover:opacity-100"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                </button>
                                <div wire:loading.flex wire:target="uploads" class="absolute inset-0 items-center justify-center bg-white/70 text-xs font-medium text-slate-700">
                                    {{ __('common.loading') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div
                    x-data="{ uploading: false, progress: 0 }"
                    x-on:livewire-upload-start="uploading = true; progress = 0"
                    x-on:livewire-upload-progress="progress = $event.detail.progress"
                    x-on:livewire-upload-finish="uploading = false; progress = 100"
                    x-on:livewire-upload-error="uploading = false"
                    x-on:livewire-upload-cancel="uploading = false"
                >
                    <label class="mt-3 flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-4 text-sm font-medium text-slate-600 transition hover:border-violet-400 hover:text-violet-700">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V6.75Z"/></svg>
                        {{ __('posts.composer.upload_media') }}
                        <input type="file" wire:model="uploads" multiple accept="image/*,video/mp4,video/quicktime,video/webm" class="sr-only">
                    </label>

                    <div x-show="uploading" x-cloak class="mt-3">
                        <div class="flex items-center justify-between text-xs font-medium text-slate-500">
                            <span>جارٍ رفع الملف…</span>
                            <span x-text="progress + '%'"></span>
                        </div>
                        <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-slate-200">
                            <div class="h-2 rounded-full bg-violet-600 transition-all duration-150" :style="`width: ${progress}%`"></div>
                        </div>
                    </div>
                </div>

                <p class="mt-1.5 text-xs text-slate-400">{{ __('posts.composer.upload_hint') }}</p>
                @error('uploads.*')
                    <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </section>

            {{-- Platform specific options --}}
            @php $providers = $this->selectedProviders; @endphp

            @if (count($providers) > 0)
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.platform_options') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('posts.composer.platform_options_hint') }}</p>

                    <div class="mt-3 space-y-4">
                        @if (in_array('pinterest', $providers, true))
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-600">{{ __('posts.composer.pinterest_board') }}</label>
                                <select wire:model="platformOptions.pinterest.board_id"
                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-200">
                                    <option value="">{{ __('posts.composer.pinterest_board_placeholder') }}</option>
                                    @foreach ($this->pinterestBoards as $board)
                                        <option value="{{ $board['id'] }}">{{ $board['name'] }}</option>
                                    @endforeach
                                </select>
                                @error('platformOptions.pinterest.board_id')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        @if (in_array('youtube', $providers, true))
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-600">{{ __('posts.composer.youtube_title') }}</label>
                                    <input type="text" wire:model="platformOptions.youtube.title" maxlength="95"
                                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-200">
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-600">{{ __('posts.composer.visibility') }}</label>
                                    <select wire:model="platformOptions.youtube.privacy"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-200">
                                        <option value="public">{{ __('posts.composer.privacy_public') }}</option>
                                        <option value="unlisted">{{ __('posts.composer.privacy_unlisted') }}</option>
                                        <option value="private">{{ __('posts.composer.privacy_private') }}</option>
                                    </select>
                                </div>
                            </div>
                        @endif

                        @if (in_array('tiktok', $providers, true))
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-600">{{ __('posts.composer.visibility') }}</label>
                                <select wire:model="platformOptions.tiktok.privacy"
                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-200">
                                    <option value="PUBLIC_TO_EVERYONE">{{ __('posts.composer.privacy_public') }}</option>
                                    <option value="MUTUAL_FOLLOW_FRIENDS">{{ __('posts.composer.tiktok_friends') }}</option>
                                    <option value="SELF_ONLY">{{ __('posts.composer.privacy_private') }}</option>
                                </select>
                            </div>

                            <div class="flex flex-wrap gap-4 text-xs text-slate-600">
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="platformOptions.tiktok.allow_comments" class="h-4 w-4 rounded border-slate-300 text-violet-600">
                                    {{ __('posts.composer.allow_comments') }}
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="platformOptions.tiktok.allow_duet" class="h-4 w-4 rounded border-slate-300 text-violet-600">
                                    {{ __('posts.composer.allow_duet') }}
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="platformOptions.tiktok.allow_stitch" class="h-4 w-4 rounded border-slate-300 text-violet-600">
                                    {{ __('posts.composer.allow_stitch') }}
                                </label>
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Schedule --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.schedule_section') }}</h2>

                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 text-sm transition {{ $publishMode === 'now' ? 'border-violet-500 bg-violet-50/60 ring-1 ring-violet-200' : 'border-slate-200 hover:border-slate-300' }}">
                        <input type="radio" wire:model.live="publishMode" value="now" class="h-4 w-4 border-slate-300 text-violet-600 focus:ring-violet-500">
                        <span class="font-medium text-slate-800">{{ __('posts.composer.publish_immediately') }}</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 text-sm transition {{ $publishMode === 'schedule' ? 'border-violet-500 bg-violet-50/60 ring-1 ring-violet-200' : 'border-slate-200 hover:border-slate-300' }}">
                        <input type="radio" wire:model.live="publishMode" value="schedule" class="h-4 w-4 border-slate-300 text-violet-600 focus:ring-violet-500">
                        <span class="font-medium text-slate-800">{{ __('posts.composer.later') }}</span>
                    </label>
                </div>

                @if ($publishMode === 'schedule')
                    <div class="mt-4">
                        <label for="scheduledAt" class="mb-1.5 block text-xs font-medium text-slate-600">{{ __('posts.composer.schedule_at') }}</label>
                        <input
                            id="scheduledAt"
                            type="datetime-local"
                            wire:model="scheduledAt"
                            min="{{ now()->format('Y-m-d\TH:i') }}"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200 sm:w-auto"
                        >
                        @error('scheduledAt')
                            <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-slate-400">{{ __('posts.composer.timezone', ['timezone' => $timezone]) }}</p>
                    </div>
                @endif
            </section>
        </div>

        {{-- Preview + actions --}}
        <aside class="space-y-4">
            <div class="sticky top-4 space-y-4">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('posts.composer.preview') }}</h2>

                    @php $preview = $this->selectedAccounts->first(); @endphp

                    @if ($preview === null)
                        <p class="mt-6 rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                            {{ __('posts.composer.preview_empty_account') }}
                        </p>
                    @else
                        <div class="mt-3 overflow-hidden rounded-xl border border-slate-200">
                            <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3">
                                <span class="grid h-9 w-9 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">
                                    {{ $preview->initials() }}
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $preview->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $preview->provider->shortName() }}</p>
                                </div>
                            </div>

                            @php $previewMedia = $existingMedia->first(); $previewUpload = $uploads[0] ?? null; @endphp
                            @if ($previewMedia?->isImage())
                                <img src="{{ $previewMedia->url() }}" alt="" class="max-h-56 w-full object-cover">
                            @elseif ($previewUpload && str_starts_with((string) $previewUpload->getMimeType(), 'image'))
                                <img src="{{ $previewUpload->temporaryUrl() }}" alt="" class="max-h-56 w-full object-cover">
                            @endif

                            <p class="whitespace-pre-line px-4 py-3 text-sm leading-relaxed text-slate-700">
                                {{ $caption !== '' ? $caption : __('posts.composer.preview_empty') }}
                            </p>
                        </div>

                        <p class="mt-2 text-[11px] text-slate-400">
                            {{ __('posts.composer.selected', ['count' => count($accountIds)]) }}
                        </p>
                    @endif
                </section>

                <section class="space-y-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700 disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="publishNow">{{ $publishMode === 'schedule' ? __('posts.composer.schedule_post') : __('posts.composer.publish_now') }}</span>
                        <span wire:loading wire:target="publishNow">{{ __('common.loading') }}</span>
                    </button>

                    @if ($publishMode === 'schedule')
                        <button
                            type="button"
                            wire:click="schedule"
                            wire:loading.attr="disabled"
                            class="flex w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                        >
                            {{ __('posts.composer.update_post') }}
                        </button>
                    @endif

                    <button
                        type="button"
                        wire:click="saveDraft"
                        wire:loading.attr="disabled"
                        class="flex w-full items-center justify-center rounded-xl px-4 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 disabled:opacity-60"
                    >
                        {{ __('posts.composer.save_draft') }}
                    </button>
                </section>
            </div>
        </aside>
    </form>
</div>
