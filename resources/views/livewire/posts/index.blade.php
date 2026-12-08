<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('posts.index.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('posts.index.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (\App\Models\Setting::bool('features.import', true))
            <button
                type="button"
                wire:click="import"
                wire:loading.attr="disabled"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-60"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v12m0 0 4.5-4.5M12 16.5 7.5 12M4.5 19.5h15"/></svg>
                <span wire:loading.remove wire:target="import">{{ __('posts.index.import_previous') }}</span>
                <span wire:loading wire:target="import">{{ __('common.loading') }}</span>
            </button>
            @endif

            <a href="{{ route('composer') }}" class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('dashboard.new_post') }}
            </a>
        </div>
    </header>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-1.5">
            <button
                type="button"
                wire:click="$set('status', '')"
                class="rounded-full px-3 py-1.5 text-xs font-semibold transition {{ $status === '' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' }}"
            >
                {{ __('common.all') }} <span class="opacity-70">({{ $counts['all'] }})</span>
            </button>
            @foreach ($statuses as $case)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $case->value }}')"
                    class="rounded-full px-3 py-1.5 text-xs font-semibold transition {{ $status === $case->value ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' }}"
                >
                    {{ $case->label() }}
                    <span class="opacity-70">({{ $counts[$case->value] ?? 0 }})</span>
                </button>
            @endforeach
        </div>

        <div class="relative">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('posts.index.search_placeholder') }}"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 pe-9 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200 sm:w-64"
            >
            <svg class="pointer-events-none absolute end-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
        </div>
    </div>

    @if ($posts->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
            <p class="text-sm font-semibold text-slate-900">{{ __('posts.index.empty') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('posts.index.empty_hint') }}</p>
            <a href="{{ route('composer') }}" class="mt-4 inline-block rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">
                {{ __('dashboard.new_post') }}
            </a>
        </div>
    @else
        @if (\App\Models\Setting::bool('features.bulk_delete', true))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                <input type="checkbox" wire:model.live="selectAll" class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                {{ __('posts.index.select_all') }}
            </label>

            <div class="flex items-center gap-3">
                <span class="text-xs font-medium text-slate-500">{{ __('posts.index.selected_count', ['count' => count($selected)]) }}</span>

                <button
                    type="button"
                    wire:click="bulkDelete"
                    wire:confirm="{{ __('posts.index.delete_confirm_combined') }}"
                    wire:loading.attr="disabled"
                    @disabled(count($selected) === 0)
                    class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {{ __('posts.index.delete_selected') }}
                </button>
            </div>
        </div>
        @endif

        <div class="space-y-3">
            @foreach ($posts as $post)
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-4 p-5 sm:flex-row">
                        <div class="flex flex-1 gap-4">
                            <label class="mt-1 inline-flex cursor-pointer items-start">
                                <input type="checkbox" wire:model.live="selected" value="{{ $post->id }}" class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            </label>

                            @php $thumb = $post->media->first(); @endphp
                            @if ($thumb)
                                <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                                    @if ($thumb->isImage())
                                        <img src="{{ $thumb->url() }}" alt="" class="h-full w-full object-cover">
                                    @else
                                        <div class="grid h-full w-full place-items-center bg-slate-900 text-[10px] font-semibold text-white">{{ __('common.video') }}</div>
                                    @endif
                                </div>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $post->status->badgeClasses() }}">
                                        {{ $post->status->label() }}
                                    </span>
                                    <span class="text-[11px] text-slate-400">{{ $post->created_at->translatedFormat('j M Y - H:i') }}</span>
                                    @if ($post->scheduled_at)
                                        <span class="text-[11px] text-amber-600">{{ __('posts.index.scheduled_for') }}: {{ $post->scheduled_at->translatedFormat('j M Y - H:i') }}</span>
                                    @endif
                                    @if ($post->published_at)
                                        <span class="text-[11px] text-emerald-600">{{ __('posts.index.published') }}: {{ $post->published_at->translatedFormat('j M Y - H:i') }}</span>
                                    @endif
                                </div>

                                <p class="mt-1.5 line-clamp-2 text-sm text-slate-700">
                                    {{ \Illuminate\Support\Str::limit($post->caption, 220) ?: '-' }}
                                </p>

                                <div class="mt-2.5 flex flex-wrap gap-1.5">
                                    @forelse ($post->targets as $target)
                                        @php $account = $target->socialAccount; @endphp
                                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-50 px-2 py-1 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200">
                                            <span class="h-1.5 w-1.5 rounded-full {{ match ($target->status->value) {
                                                'published' => 'bg-emerald-500',
                                                'failed' => 'bg-rose-500',
                                                'pending' => 'bg-amber-500',
                                                'processing' => 'bg-indigo-500',
                                                default => 'bg-slate-400',
                                            } }}"></span>
                                            {{ $account?->name ?? '-' }}
                                            @if ($target->meta['is_short'] ?? false)
                                                <span class="rounded bg-rose-100 px-1 text-[9px] font-bold uppercase text-rose-700">Short</span>
                                            @endif
                                            @if ($target->status->value === 'failed')
                                                <button
                                                    type="button"
                                                    wire:click="retry({{ $target->id }})"
                                                    title="{{ __('common.retry') }}"
                                                    class="ms-1 rounded px-1 text-[10px] font-bold text-violet-700 hover:bg-violet-100"
                                                >
                                                    {{ __('common.retry') }}
                                                </button>
                                            @endif
                                        </span>
                                    @empty
                                        <span class="text-[11px] text-slate-400">{{ __('posts.index.no_targets') }}</span>
                                    @endforelse
                                </div>

                                @php $failedTarget = $post->targets->firstWhere('error_message', '!=', null); @endphp
                                @if ($failedTarget?->status->value === 'failed')
                                    <p class="mt-2 line-clamp-1 text-[11px] text-rose-600">{{ $failedTarget->error_message }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-row items-start gap-2 border-slate-100 sm:w-32 sm:flex-col sm:border-s sm:ps-4">
                            @if ($post->targets->contains(fn ($target) => $target->canRetry()))
                                <button
                                    type="button"
                                    wire:click="retryAll({{ $post->id }})"
                                    class="rounded-lg border border-violet-200 bg-violet-50 px-3 py-1.5 text-xs font-semibold text-violet-700 hover:bg-violet-100"
                                >
                                    {{ __('posts.index.retry_all') }}
                                </button>
                            @endif

                            @if ($post->isEditable())
                                <a href="{{ route('composer', $post) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    {{ __('posts.index.edit_post') }}
                                </a>
                            @else
                                <a href="{{ route('calendar.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    {{ __('common.view') }}
                                </a>
                            @endif

                            @php
                                $remoteTargets = $post->targets->filter(
                                    fn ($target) => $target->external_post_id
                                        && ($target->meta['deleted_remotely_at'] ?? null) === null
                                );
                            @endphp

                            @if ($remoteTargets->isNotEmpty())
                                <button
                                    type="button"
                                    wire:click="deleteFromPlatforms({{ $post->id }})"
                                    wire:confirm="{{ __('posts.index.remote_delete_confirm') }}"
                                    class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-center text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                >
                                    {{ __('posts.index.remote_delete') }}
                                </button>
                            @endif

                            <button
                                type="button"
                                wire:click="delete({{ $post->id }})"
                                wire:confirm="{{ __('posts.index.delete_confirm_combined') }}"
                                class="rounded-lg px-3 py-1.5 text-center text-xs font-semibold text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                            >
                                {{ __('common.delete') }}
                            </button>
                        </div>
                    </div>

                    @if ($post->targets->whereNotNull('external_post_id')->isNotEmpty())
                        <div class="flex flex-wrap gap-3 border-t border-slate-100 bg-slate-50/60 px-5 py-2">
                            @foreach ($post->targets->whereNotNull('external_post_id') as $target)
                                <a href="{{ $target->external_url ?? '#' }}" target="_blank" rel="noopener noreferrer"
                                   class="inline-flex items-center gap-1 text-[11px] font-medium text-slate-600 hover:text-violet-700">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                    {{ $target->socialAccount?->name }} - {{ $target->external_post_id }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        <div>
            {{ $posts->links() }}
        </div>
    @endif
</div>
