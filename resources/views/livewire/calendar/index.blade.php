<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('calendar.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('calendar.subtitle') }}</p>
        </div>
        <a href="{{ route('composer') }}" class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700">
            {{ __('dashboard.new_post') }}
        </a>
    </header>

    <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm xl:flex-row xl:items-center xl:justify-between">
        <div class="flex items-center gap-1.5">
            <button type="button" wire:click="previous" class="rounded-lg border border-slate-300 p-2 text-slate-600 hover:bg-slate-50" aria-label="{{ __('common.previous') }}">
                <svg class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
            </button>
            <button type="button" wire:click="today" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                {{ __('calendar.today') }}
            </button>
            <button type="button" wire:click="next" class="rounded-lg border border-slate-300 p-2 text-slate-600 hover:bg-slate-50" aria-label="{{ __('common.next') }}">
                <svg class="h-4 w-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
            </button>

            <p class="ms-2 text-sm font-semibold text-slate-900">
                @if ($mode === 'month')
                    {{ $monthAnchor->translatedFormat('F Y') }}
                @else
                    {{ $monthAnchor->copy()->startOfWeek(\Carbon\Carbon::SUNDAY)->translatedFormat('j M') }}
-
                    {{ $monthAnchor->copy()->endOfWeek(\Carbon\Carbon::SATURDAY)->translatedFormat('j M Y') }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">{{ __('calendar.scheduled_count', ['count' => $scheduledCount]) }}</span>
            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">{{ __('calendar.published_count', ['count' => $publishedCount]) }}</span>

            <select
                wire:model.live="accountId"
                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 outline-none focus:border-violet-500"
            >
                <option value="">{{ __('calendar.all_accounts') }}</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                @endforeach
            </select>

            <div class="flex rounded-lg bg-slate-100 p-0.5">
                <button type="button" wire:click="setMode('month')" class="rounded-md px-2.5 py-1 text-xs font-semibold transition {{ $mode === 'month' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500' }}">
                    {{ __('calendar.month') }}
                </button>
                <button type="button" wire:click="setMode('week')" class="rounded-md px-2.5 py-1 text-xs font-semibold transition {{ $mode === 'week' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500' }}">
                    {{ __('calendar.week') }}
                </button>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center">
            @foreach (__('calendar.weekdays') as $weekday)
                <div class="px-2 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $weekday }}</div>
            @endforeach
        </div>

        @foreach (array_chunk($days, 7) as $week)
            <div class="grid grid-cols-7 divide-x divide-slate-100 rtl:divide-x-reverse border-b border-slate-100 last:border-b-0">
                @foreach ($week as $day)
                    <div class="min-h-28 {{ $mode === 'week' ? 'min-h-64' : '' }} p-1.5 align-top {{ $day['current'] ? 'bg-white' : 'bg-slate-50/70' }}">
                        <div class="flex items-center gap-1">
                            <span class="grid h-6 w-6 place-items-center rounded-full text-[11px] font-semibold {{ $day['today'] ? 'bg-violet-600 text-white' : ($day['current'] ? 'text-slate-700' : 'text-slate-400') }}">
                                {{ $day['date']->day }}
                            </span>
                            @if ($day['events']->isNotEmpty())
                                <span class="ms-auto text-[10px] text-slate-400">{{ $day['events']->count() }}</span>
                            @endif
                        </div>

                        <div class="mt-1 space-y-1">
                            @php $limit = $mode === 'week' ? 12 : 3; @endphp
                            @foreach ($day['events']->take($limit) as $event)
                                @php
                                    $status = $event['post']->status;
                                    $chip = $event['published']
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                        : ($status === \App\Enums\PostStatus::Partial ? 'bg-orange-50 text-orange-700 ring-orange-200' : 'bg-amber-50 text-amber-700 ring-amber-200');
                                @endphp
                                <a
                                    href="{{ route('composer', $event['post']) }}"
                                    class="block truncate rounded-md px-1.5 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $chip }}"
                                    title="{{ $event['post']->caption }}"
                                >
                                    <span class="opacity-70">{{ $event['at']->format('H:i') }}</span>
                                    {{ \Illuminate\Support\Str::limit($event['post']->caption, 40) ?: $event['post']->targets->first()?->socialAccount?->name }}
                                </a>
                            @endforeach

                            @if ($day['events']->count() > $limit)
                                <p class="px-1 text-[10px] font-medium text-slate-400">
                                    {{ __('calendar.more', ['count' => $day['events']->count() - $limit]) }}
                                </p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-4 text-[11px] text-slate-500">
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span>{{ __('calendar.event_scheduled') }}</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-orange-400"></span>{{ __('posts.status.partial') }}</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ __('calendar.event_published') }}</span>
    </div>
</div>
