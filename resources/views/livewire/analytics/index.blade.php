<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('analytics.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('analytics.subtitle') }}</p>
        </div>
        <button
            type="button"
            wire:click="sync"
            wire:loading.attr="disabled"
            class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800 disabled:opacity-60"
        >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
            <span wire:loading.remove wire:target="sync">{{ __('analytics.sync') }}</span>
            <span wire:loading wire:target="sync">{{ __('analytics.syncing') }}</span>
        </button>
    </header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            ['key' => 'impressions', 'label' => __('analytics.impressions'), 'tone' => 'text-violet-600 bg-violet-50'],
            ['key' => 'reach', 'label' => __('analytics.reach'), 'tone' => 'text-sky-600 bg-sky-50'],
            ['key' => 'reactions', 'label' => __('analytics.reactions'), 'tone' => 'text-rose-600 bg-rose-50'],
            ['key' => 'comments', 'label' => __('analytics.comments'), 'tone' => 'text-amber-600 bg-amber-50'],
            ['key' => 'shares', 'label' => __('analytics.shares'), 'tone' => 'text-emerald-600 bg-emerald-50'],
        ] as $metric)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="inline-flex rounded-lg px-2 py-1 text-[11px] font-semibold {{ $metric['tone'] }}">{{ $metric['label'] }}</span>
                <p class="mt-3 text-2xl font-semibold text-slate-900">{{ number_format($totals[$metric['key']]) }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-semibold text-slate-900">{{ __('analytics.per_account') }}</h2>

            @if ($byAccount->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('analytics.no_data') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.account') }}</th>
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.impressions') }}</th>
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.reactions') }}</th>
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.comments') }}</th>
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.shares') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($byAccount as $row)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $row['account']?->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $row['account']?->provider->label() }} | {{ $row['posts'] }} {{ __('common.posts') }}</p>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($row['impressions']) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($row['reactions']) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($row['comments']) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($row['shares']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-semibold text-slate-900">{{ __('analytics.per_post') }}</h2>

            @if ($rows->isEmpty())
                <div class="px-5 py-10 text-center">
                    <p class="text-sm font-semibold text-slate-900">{{ __('analytics.no_data') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('analytics.no_data_hint') }}</p>
                </div>
            @else
                <div class="max-h-[28rem] overflow-y-auto scrollbar-thin">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.post') }}</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.impressions') }}</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.reactions') }}</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('analytics.last_updated') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rows as $target)
                                @php
                                    $a = $target->analytics;
                                    $unavailable = $a !== null && $a->source === 'error';
                                    $errorText = $a?->meta['error'] ?? null;
                                    $notProvided = $a?->meta['unavailable'] ?? [];
                                    $impressionsMissing = $unavailable || in_array('impressions', $notProvided, true);
                                    $reactionsMissing = $unavailable || in_array('reactions', $notProvided, true);
                                @endphp
                                <tr>
                                    <td class="max-w-[16rem] px-5 py-3">
                                        <p class="line-clamp-1 font-medium text-slate-900">{{ \Illuminate\Support\Str::limit($target->post?->caption, 60) ?: '-' }}</p>
                                        <p class="text-[11px] text-slate-500">{{ $target->socialAccount?->name }}</p>
                                        @if ($unavailable && $errorText)
                                            <p class="mt-0.5 line-clamp-1 text-[10px] text-rose-600" title="{{ $errorText }}">{{ $errorText }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 {{ $impressionsMissing ? 'text-amber-600' : 'text-slate-700' }}" title="{{ $errorText ?? __('analytics.unavailable') }}">
                                        {{ $a === null ? '-' : ($impressionsMissing ? __('analytics.unavailable') : number_format($a->impressions)) }}
                                    </td>
                                    <td class="px-5 py-3 {{ $reactionsMissing ? 'text-amber-600' : 'text-slate-700' }}" title="{{ $errorText }}">
                                        {{ $a === null ? '-' : ($reactionsMissing ? __('analytics.unavailable') : number_format($a->reactions)) }}
                                    </td>
                                    <td class="px-5 py-3 text-[11px] text-slate-500">
                                        {{ $a?->fetched_at?->diffForHumans() ?? __('analytics.never_synced') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>
