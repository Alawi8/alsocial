<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('settings.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('settings.subtitle') }}</p>
        </div>
        <a href="{{ route('developers.index') }}"
           class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m6.75 7.5 3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
            {{ __('settings.developers_link') }}
        </a>
    </header>

    @foreach ([
        ['title' => __('settings.section_features'), 'desc' => __('settings.section_features_hint'), 'items' => $features],
        ['title' => __('settings.section_errors'), 'desc' => __('settings.section_errors_hint'), 'items' => $errorSettings],
    ] as $section)
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">{{ $section['title'] }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ $section['desc'] }}</p>
            </div>

            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-2.5 text-start font-medium">{{ __('settings.setting') }}</th>
                        <th class="px-5 py-2.5 text-start font-medium">{{ __('settings.status') }}</th>
                        <th class="px-5 py-2.5 text-end font-medium">{{ __('settings.action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($section['items'] as $key => $label)
                        <tr wire:key="setting-{{ $key }}">
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-900">{{ $label }}</p>
                                <p class="text-[11px] text-slate-400">{{ $key }}</p>
                            </td>
                            <td class="px-5 py-3">
                                @if (! empty($values[$key]))
                                    <span class="inline-flex rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-emerald-700">{{ __('settings.enabled') }}</span>
                                @else
                                    <span class="inline-flex rounded-lg bg-slate-100 px-2 py-1 text-[11px] font-semibold text-slate-600">{{ __('settings.disabled') }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-end">
                                <button type="button"
                                        wire:click="toggle('{{ $key }}')"
                                        wire:loading.attr="disabled"
                                        class="relative inline-flex h-6 w-11 items-center rounded-full transition {{ ! empty($values[$key]) ? 'bg-violet-600' : 'bg-slate-300' }}">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition {{ ! empty($values[$key]) ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endforeach

    @if (! empty($values['ui.show_error_logs']))
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" wire:key="error-log">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('settings.error_log') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('settings.error_log_hint') }}</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="refreshErrors"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        {{ __('settings.refresh') }}
                    </button>
                    <button type="button" wire:click="clearErrors" wire:confirm="{{ __('settings.clear_confirm') }}"
                            class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        {{ __('settings.clear') }}
                    </button>
                </div>
            </div>

            @if (empty($errors))
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('settings.no_errors') }}</p>
            @else
                <div class="max-h-[28rem] overflow-auto">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-2.5 text-start font-medium">#</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('settings.error_message') }}</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('settings.error_url') }}</th>
                                <th class="px-5 py-2.5 text-start font-medium">{{ __('settings.error_time') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($errors as $error)
                                <tr wire:key="error-{{ $error['id'] }}">
                                    <td class="px-5 py-3 text-[11px] text-slate-400">{{ $error['id'] }}</td>
                                    <td class="max-w-[26rem] px-5 py-3">
                                        <p class="line-clamp-2 text-slate-800">{{ $error['message'] }}</p>
                                        <p class="mt-0.5 text-[10px] text-slate-400">{{ $error['exception'] }}</p>
                                    </td>
                                    <td class="max-w-[18rem] px-5 py-3 text-[11px] text-slate-500">
                                        <span class="line-clamp-1">{{ $error['method'] }} {{ $error['url'] }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-[11px] text-slate-500">{{ $error['at'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
