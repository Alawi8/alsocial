@php
    $cards = [
        ['key' => 'accounts', 'label' => __('dashboard.connected_accounts'), 'value' => $stats['accounts'], 'color' => 'text-violet-600 bg-violet-50', 'route' => route('accounts.index')],
        ['key' => 'published', 'label' => __('dashboard.published_posts'), 'value' => $stats['published'], 'color' => 'text-emerald-600 bg-emerald-50', 'route' => route('posts.index', ['status' => 'published'])],
        ['key' => 'scheduled', 'label' => __('dashboard.scheduled_posts'), 'value' => $stats['scheduled'], 'color' => 'text-amber-600 bg-amber-50', 'route' => route('calendar.index')],
        ['key' => 'drafts', 'label' => __('dashboard.drafts'), 'value' => $stats['drafts'], 'color' => 'text-slate-600 bg-slate-100', 'route' => route('posts.index', ['status' => 'draft'])],
        ['key' => 'failed', 'label' => __('dashboard.failed_publications'), 'value' => $stats['failed'], 'color' => 'text-rose-600 bg-rose-50', 'route' => route('posts.index', ['status' => 'failed'])],
    ];
@endphp

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('dashboard.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('dashboard.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('accounts.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                {{ __('dashboard.manage_accounts') }}
            </a>
            <a href="{{ route('composer') }}" class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('dashboard.new_post') }}
            </a>
        </div>
    </header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($cards as $card)
            <a href="{{ $card['route'] }}" class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-center justify-between">
                    <span class="grid h-10 w-10 place-items-center rounded-xl {{ $card['color'] }}">
                        @switch($card['key'])
                            @case('accounts')
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z"/></svg>
                                @break
                            @case('published')
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                @break
                            @case('scheduled')
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                @break
                            @case('drafts')
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                                @break
                            @default
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                        @endswitch
                    </span>
                    <span class="text-2xl font-semibold text-slate-900">{{ number_format($card['value']) }}</span>
                </div>
                <p class="mt-4 text-sm font-medium text-slate-600 group-hover:text-slate-900">{{ $card['label'] }}</p>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('dashboard.upcoming') }}</h2>
                <a href="{{ route('calendar.index') }}" class="text-xs font-medium text-violet-700 hover:underline">{{ __('dashboard.open_calendar') }}</a>
            </div>

            @if ($upcoming->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('dashboard.empty_upcoming') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($upcoming as $post)
                        <li class="flex items-start gap-3 px-5 py-4">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-amber-50 text-amber-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-900">{{ \Illuminate\Support\Str::limit($post->caption, 90) ?: __('common.no_data') }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ $post->scheduled_at?->translatedFormat('l j M Y - H:i') }}
                                    <span class="mx-1 text-slate-300">|</span>
                                    <span>{{ __('common.targets') }}: <span dir="ltr">{{ $post->targets->count() }}</span></span>
                                </p>
                            </div>
                            <a href="{{ route('composer', $post) }}" class="rounded-lg px-2 py-1 text-xs font-medium text-violet-700 hover:bg-violet-50">{{ __('common.edit') }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('dashboard.failed_operations') }}</h2>
                <a href="{{ route('posts.index') }}" class="text-xs font-medium text-violet-700 hover:underline">{{ __('common.all') }}</a>
            </div>

            @if ($failing->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('dashboard.empty_failed') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($failing as $target)
                        <li class="px-5 py-4">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $target->socialAccount?->name }}</p>
                            <p class="mt-0.5 line-clamp-2 text-xs text-rose-600">{{ $target->error_message }}</p>
                            <div class="mt-2 flex items-center justify-between">
                                <span class="text-[11px] text-slate-400">{{ $target->last_attempted_at?->diffForHumans() }}</span>
                                <button
                                    type="button"
                                    wire:click="retry({{ $target->id }})"
                                    wire:loading.attr="disabled"
                                    class="rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                                >
                                    {{ __('common.retry') }}
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('dashboard.recent_posts') }}</h2>
            <a href="{{ route('posts.index') }}" class="text-xs font-medium text-violet-700 hover:underline">{{ __('common.all') }}</a>
        </div>

        @if ($recent->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('dashboard.empty_recent') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-start font-medium">{{ __('common.posts') }}</th>
                            <th class="px-5 py-3 text-start font-medium">{{ __('common.status') }}</th>
                            <th class="px-5 py-3 text-start font-medium">{{ __('common.targets') }}</th>
                            <th class="px-5 py-3 text-start font-medium">{{ __('common.date') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($recent as $post)
                            <tr class="hover:bg-slate-50/60">
                                <td class="max-w-xs px-5 py-3">
                                    <a href="{{ route('composer', $post) }}" class="line-clamp-1 font-medium text-slate-900 hover:text-violet-700">
                                        {{ \Illuminate\Support\Str::limit($post->caption, 80) ?: __('common.none') }}
                                    </a>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset {{ $post->status->badgeClasses() }}">
                                        {{ $post->status->label() }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ $post->targets->map(fn ($target) => $target->socialAccount?->name)->filter()->take(2)->join(' / ') ?: '-' }}
                                    @if ($post->targets->count() > 2)
                                        <span class="text-xs text-slate-400">+{{ $post->targets->count() - 2 }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-500">
                                    {{ ($post->published_at ?? $post->scheduled_at)?->translatedFormat('j M Y, H:i') ?? $post->created_at->translatedFormat('j M Y') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
