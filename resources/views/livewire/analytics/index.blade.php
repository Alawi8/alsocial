@php
    $showErrors = \App\Models\Setting::bool('ui.show_errors', true);
    $showRaw = \App\Models\Setting::bool('ui.show_api_raw', false);

    $spark = function (array $values, int $width = 130, int $height = 36): string {
        $max = max(1, max($values ?: [0]));
        $count = max(1, count($values) - 1);
        $points = [];

        foreach ($values as $i => $value) {
            $x = ($i / $count) * ($width - 4) + 2;
            $y = $height - 3 - (($value / $max) * ($height - 8));
            $points[] = round($x, 1).','.round($y, 1);
        }

        return implode(' ', $points);
    };

    $chart = function (array $values, int $width = 1000, int $height = 240): array {
        $max = max(1, max($values ?: [0]));
        $count = max(1, count($values) - 1);
        $pad = 12;
        $points = [];

        foreach ($values as $i => $value) {
            $x = $pad + ($i / $count) * ($width - 2 * $pad);
            $y = $height - $pad - (($value / $max) * ($height - 2 * $pad));
            $points[] = round($x, 1).','.round($y, 1);
        }

        $line = implode(' ', $points);

        return [
            'line' => $line,
            'area' => $pad.','.($height - $pad).' '.$line.' '.($width - $pad).','.($height - $pad),
            'max' => $max,
        ];
    };

    $delta = function (int $current, int $previous): ?float {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    };

    $engagementTotal = $totals['reactions'] + $totals['comments'] + $totals['shares'];
    $previousEngagement = $previous['reactions'] + $previous['comments'] + $previous['shares'];
    $previousBase = $previous['impressions'] > 0 ? $previous['impressions'] : $previous['reach'];
    $previousRate = $previousBase > 0 ? round($previousEngagement / $previousBase * 100, 2) : 0.0;

    $kpis = [
        ['label' => __('analytics.impressions'), 'tone' => 'from-violet-500 to-indigo-500', 'value' => $totals['impressions'], 'delta' => $delta($totals['impressions'], $previous['impressions']), 'spark' => array_column($series, 'impressions')],
        ['label' => __('analytics.reach'), 'tone' => 'from-sky-500 to-cyan-500', 'value' => $totals['reach'], 'delta' => $delta($totals['reach'], $previous['reach']), 'spark' => array_column($series, 'reach')],
        ['label' => __('analytics.engagement_rate'), 'tone' => 'from-emerald-500 to-teal-500', 'value' => $totals['engagement_rate'], 'delta' => $delta((int) round($totals['engagement_rate'] * 100), (int) round($previousRate * 100)), 'spark' => array_map(fn ($day) => $day['engagement'], $series), 'suffix' => '%'],
        ['label' => __('analytics.reactions'), 'tone' => 'from-rose-500 to-pink-500', 'value' => $totals['reactions'], 'delta' => $delta($totals['reactions'], $previous['reactions']), 'spark' => array_column($series, 'engagement')],
        ['label' => __('analytics.comments'), 'tone' => 'from-amber-500 to-orange-500', 'value' => $totals['comments'], 'delta' => $delta($totals['comments'], $previous['comments']), 'spark' => array_column($series, 'engagement')],
        ['label' => __('analytics.shares'), 'tone' => 'from-lime-500 to-green-500', 'value' => $totals['shares'], 'delta' => $delta($totals['shares'], $previous['shares']), 'spark' => array_column($series, 'engagement')],
        ['label' => __('analytics.clicks'), 'tone' => 'from-indigo-500 to-blue-500', 'value' => $totals['clicks'], 'delta' => $delta($totals['clicks'], $previous['clicks']), 'spark' => array_column($series, 'clicks')],
        ['label' => __('analytics.video_views'), 'tone' => 'from-fuchsia-500 to-purple-500', 'value' => $totals['video_views'], 'delta' => $delta($totals['video_views'], $previous['video_views']), 'spark' => array_column($series, 'video_views')],
    ];

    $engagementChart = $chart(array_column($series, 'engagement'));
    $impressionsChart = $chart(array_column($series, 'impressions'));
@endphp

<div class="space-y-6">
    <header class="overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-violet-900 px-6 py-6 text-white shadow-lg">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-violet-300">{{ __('analytics.advanced') }}</p>
                <h1 class="mt-1 text-2xl font-semibold">{{ __('analytics.title') }}</h1>
                <p class="mt-1 text-sm text-slate-300">{{ __('analytics.subtitle') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="inline-flex rounded-xl bg-white/10 p-1 text-xs font-semibold">
                    @foreach ([7, 30, 90] as $period)
                        <button type="button"
                                wire:click="setPeriod({{ $period }})"
                                class="rounded-lg px-3 py-1.5 transition {{ $days === $period ? 'bg-white text-slate-900' : 'text-slate-200 hover:bg-white/10' }}">
                            {{ __('analytics.period_'.$period) }}
                        </button>
                    @endforeach
                </div>

                <button type="button" wire:click="sync" wire:loading.attr="disabled"
                        class="inline-flex items-center gap-2 rounded-xl bg-white px-3.5 py-2 text-sm font-semibold text-slate-900 shadow-sm transition hover:bg-slate-100 disabled:opacity-60">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span wire:loading.remove wire:target="sync">{{ __('analytics.sync') }}</span>
                    <span wire:loading wire:target="sync">{{ __('analytics.syncing') }}</span>
                </button>
            </div>
        </div>
    </header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($kpis as $kpi)
            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r {{ $kpi['tone'] }}"></div>

                <div class="flex items-start justify-between gap-2">
                    <p class="text-xs font-medium text-slate-500">{{ $kpi['label'] }}</p>
                    @if ($kpi['delta'] !== null)
                        <span class="inline-flex items-center gap-1 rounded-lg px-1.5 py-0.5 text-[11px] font-semibold {{ $kpi['delta'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                            {{ $kpi['delta'] >= 0 ? '+' : '' }}{{ $kpi['delta'] }}%
                        </span>
                    @endif
                </div>

                <p class="mt-2 text-3xl font-semibold text-slate-900">
                    {{ number_format($kpi['value'], is_float($kpi['value']) ? 2 : 0) }}{{ $kpi['suffix'] ?? '' }}
                </p>

                <svg class="mt-3 h-9 w-full" viewBox="0 0 130 36" preserveAspectRatio="none">
                    <polyline points="{{ $spark($kpi['spark']) }}" fill="none" stroke="currentColor" stroke-width="2" class="text-violet-400" stroke-linecap="round" />
                </svg>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.daily_engagement') }}</h2>
                <span class="text-[11px] text-slate-400">{{ __('analytics.last_days', ['days' => $days]) }}</span>
            </div>

            <svg class="mt-3 h-56 w-full" viewBox="0 0 1000 240" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="engagementFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#8b5cf6" stop-opacity="0.35"/>
                        <stop offset="100%" stop-color="#8b5cf6" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <polygon points="{{ $engagementChart['area'] }}" fill="url(#engagementFill)" />
                <polyline points="{{ $engagementChart['line'] }}" fill="none" stroke="#7c3aed" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
            </svg>

            <div class="mt-2 flex justify-between text-[11px] text-slate-400">
                <span>{{ $series[0]['label'] }}</span>
                <span>{{ $series[(int) floor(count($series) / 2)]['label'] }}</span>
                <span>{{ $series[count($series) - 1]['label'] }}</span>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.daily_impressions') }}</h2>
                <span class="text-[11px] text-slate-400">{{ __('analytics.last_days', ['days' => $days]) }}</span>
            </div>

            <svg class="mt-3 h-56 w-full" viewBox="0 0 1000 240" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="impressionsFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#0ea5e9" stop-opacity="0.35"/>
                        <stop offset="100%" stop-color="#0ea5e9" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <polygon points="{{ $impressionsChart['area'] }}" fill="url(#impressionsFill)" />
                <polyline points="{{ $impressionsChart['line'] }}" fill="none" stroke="#0284c7" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
            </svg>

            <div class="mt-2 flex justify-between text-[11px] text-slate-400">
                <span>{{ $series[0]['label'] }}</span>
                <span>{{ $series[(int) floor(count($series) / 2)]['label'] }}</span>
                <span>{{ $series[count($series) - 1]['label'] }}</span>
            </div>
        </section>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-2">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.platform_breakdown') }}</h2>

            @if ($platforms->isEmpty())
                <p class="py-8 text-center text-sm text-slate-500">{{ __('analytics.no_data') }}</p>
            @else
                <div class="mt-4 space-y-4">
                    @php $maxEngagement = max(1, $platforms->max('engagement')); @endphp
                    @foreach ($platforms as $platform)
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-800">{{ __('accounts.providers.'.$platform['provider']) }}</span>
                                <span class="text-slate-500">
                                    {{ number_format($platform['engagement']) }} {{ __('analytics.interactions') }}
                                    · {{ $platform['rate'] }}%
                                    · {{ $platform['posts'] }} {{ __('common.posts') }}
                                </span>
                            </div>
                            <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-2.5 rounded-full bg-gradient-to-r from-violet-500 to-indigo-500"
                                     style="width: {{ max(2, round($platform['engagement'] / $maxEngagement * 100)) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.availability') }}</h2>
            <p class="mt-0.5 text-[11px] text-slate-500">{{ __('analytics.availability_hint') }}</p>

            <div class="mt-4 space-y-3">
                @foreach ($availability as $item)
                    @php $percent = $item['total'] > 0 ? round($item['available'] / $item['total'] * 100) : 0; @endphp
                    <div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-medium text-slate-700">{{ __('accounts.providers.'.$item['provider']) }}</span>
                            <span class="{{ $percent >= 50 ? 'text-emerald-600' : 'text-amber-600' }}">{{ $item['available'] }}/{{ $item['total'] }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-1.5 rounded-full {{ $percent >= 50 ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $percent }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    @if ($showErrors)
        @php
            $reasonTotals = $rows->flatMap(
                fn ($target) => array_values((array) data_get($target->analytics?->meta, 'reasons', [])),
            )->countBy();
        @endphp

        @if ($reasonTotals->isNotEmpty())
            <section class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4">
                <h2 class="text-sm font-semibold text-amber-900">{{ __('analytics.error_summary') }}</h2>
                <ul class="mt-2 space-y-1 text-xs text-amber-800">
                    @foreach ($reasonTotals as $code => $count)
                        <li>• {{ __('analytics.reasons.'.$code) }} <span class="text-amber-600">({{ $count }})</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.top_posts') }}</h2>

        @if ($topPosts->isEmpty())
            <p class="py-8 text-center text-sm text-slate-500">{{ __('analytics.no_engagement') }}</p>
        @else
            <div class="mt-3 space-y-2">
                @foreach ($topPosts as $index => $target)
                    @php
                        $a = $target->analytics;
                        $engagement = $a->reactions + $a->comments + $a->shares;
                        $base = $a->impressions > 0 ? $a->impressions : $a->reach;
                        $rate = $base > 0 ? round($engagement / $base * 100, 1) : 0;
                    @endphp
                    <div class="flex items-center gap-3 rounded-xl border border-slate-100 bg-slate-50/60 px-3 py-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-white text-xs font-bold text-slate-500 ring-1 ring-slate-200">{{ $index + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-1 text-sm font-medium text-slate-800">{{ \Illuminate\Support\Str::limit($target->post?->caption, 70) ?: '-' }}</p>
                            <p class="text-[11px] text-slate-500">{{ $target->socialAccount?->provider->label() }} · {{ $target->socialAccount?->name }}</p>
                        </div>
                        <div class="text-end">
                            <p class="text-sm font-semibold text-slate-900">{{ number_format($engagement) }}</p>
                            <p class="text-[11px] text-slate-500">{{ $rate }}%</p>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <details class="group rounded-2xl border border-slate-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer items-center justify-between px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('analytics.per_post') }}</h2>
            <span class="text-[11px] text-slate-500 group-open:hidden">{{ __('analytics.show_details') }}</span>
            <span class="hidden text-[11px] text-slate-500 group-open:inline">{{ __('analytics.hide_details') }}</span>
        </summary>

        @if ($rows->isEmpty())
            <div class="px-5 pb-8 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('analytics.no_data') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('analytics.no_data_hint') }}</p>
            </div>
        @else
            <div class="max-h-[32rem] overflow-auto border-t border-slate-100">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 text-start font-medium">{{ __('analytics.post') }}</th>
                            @foreach (['impressions', 'reach', 'reactions', 'comments', 'shares', 'clicks', 'video_views'] as $field)
                                <th class="whitespace-nowrap px-3 py-2.5 text-start font-medium">{{ __('analytics.'.$field) }}</th>
                            @endforeach
                            <th class="px-4 py-2.5 text-start font-medium">{{ __('analytics.last_updated') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $target)
                            @php
                                $a = $target->analytics;
                                $meta = $a?->meta ?? [];
                                $errorText = $meta['error'] ?? null;
                                $reasons = (array) ($meta['reasons'] ?? []);
                                $firstReason = $reasons['all'] ?? (collect($reasons)->first());
                                $reasonText = $firstReason ? __('analytics.reasons.'.$firstReason) : null;
                                $missing = fn (string $key) => $a === null
                                    || in_array($a->source, ['error', 'unavailable'], true)
                                    || in_array($key, $meta['unavailable'] ?? [], true);
                                $value = fn (string $key) => $key === 'video_views'
                                    ? (int) ($meta['video_views'] ?? 0)
                                    : (int) ($a?->{$key} ?? 0);
                            @endphp
                            <tr>
                                <td class="min-w-[14rem] px-4 py-3">
                                    <p class="line-clamp-1 font-medium text-slate-900">{{ \Illuminate\Support\Str::limit($target->post?->caption, 55) ?: '-' }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $target->socialAccount?->name }} · {{ $target->socialAccount?->provider->label() }}</p>
                                    @if ($showErrors && $reasonText)
                                        <p class="mt-0.5 line-clamp-2 text-[10px] text-amber-700" title="{{ $errorText }}">{{ $reasonText }}</p>
                                    @elseif ($showErrors && $showRaw && $errorText)
                                        <p class="mt-0.5 line-clamp-2 text-[10px] text-rose-600" title="{{ $errorText }}">{{ $errorText }}</p>
                                    @endif
                                </td>

                                @foreach (['impressions', 'reach', 'reactions', 'comments', 'shares', 'clicks', 'video_views'] as $field)
                                    <td class="whitespace-nowrap px-3 py-3 {{ $missing($field) ? 'text-amber-600' : 'text-slate-700' }}"
                                        title="{{ $showErrors ? ($meta['errors'][$field] ?? $errorText ?? '') : '' }}">
                                        {{ $missing($field) ? __('analytics.unavailable') : number_format($value($field)) }}
                                    </td>
                                @endforeach

                                <td class="whitespace-nowrap px-4 py-3 text-[11px] text-slate-500">
                                    {{ $a?->fetched_at?->diffForHumans() ?? __('analytics.never_synced') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </details>
</div>
