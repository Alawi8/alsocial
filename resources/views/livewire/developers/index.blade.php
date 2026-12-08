<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ __('developers.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('developers.subtitle') }}</p>
        </div>
        <a href="{{ route('settings.index') }}"
           class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75"/></svg>
            {{ __('developers.settings_link') }}
        </a>
    </header>

    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-800">
        {{ __('developers.note') }}
    </div>

    <div class="grid gap-5 xl:grid-cols-2">
        @foreach ($platforms as $platform)
            <section class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ $platform['name'] }}</h2>
                        <p class="mt-0.5 text-[11px] text-slate-500">{{ $platform['callback'] }}</p>
                    </div>
                    @if ($platform['configured'])
                        <span class="inline-flex shrink-0 rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-emerald-700">{{ __('developers.configured') }}</span>
                    @else
                        <span class="inline-flex shrink-0 rounded-lg bg-slate-100 px-2 py-1 text-[11px] font-semibold text-slate-600">{{ __('developers.not_configured') }}</span>
                    @endif
                </div>

                <ul class="flex-1 divide-y divide-slate-100">
                    @foreach ($platform['links'] as $link)
                        <li>
                            <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer"
                               class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50">
                                <span>{{ $link['label'] }}</span>
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="border-t border-slate-100 bg-slate-50/60 px-5 py-3 text-[11px] text-slate-500">
                    {{ __('developers.callback_hint') }}
                    <code class="mt-1 block break-all rounded bg-white px-2 py-1 text-slate-700">{{ $platform['callback'] }}</code>
                </div>
            </section>
        @endforeach
    </div>
</div>
