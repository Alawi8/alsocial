<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-semibold text-slate-900">{{ __('accounts.title') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('accounts.subtitle') }}</p>
    </header>

    <section>
        <h2 class="mb-3 text-sm font-semibold text-slate-900">{{ __('accounts.available') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($available as $item)
                @php $provider = $item['provider']; @endphp
                <div class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start gap-3">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl ring-1 ring-inset {{ $provider->badgeClasses() }}">
                            @if ($provider->shortName() === 'Facebook')
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12.06C22 6.5 17.52 2 12 2S2 6.5 2 12.06c0 5 3.66 9.15 8.44 9.94v-7.03H7.9v-2.9h2.54V9.85c0-2.5 1.49-3.89 3.77-3.89 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56v1.88h2.78l-.45 2.9h-2.33V22c4.78-.79 8.44-4.94 8.44-9.94Z"/></svg>
                            @elseif ($provider->shortName() === 'YouTube')
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.5 6.19a3.02 3.02 0 0 0-2.12-2.14C19.5 3.55 12 3.55 12 3.55s-7.5 0-9.38.5A3.02 3.02 0 0 0 .5 6.19C0 8.08 0 12 0 12s0 3.92.5 5.81a3.02 3.02 0 0 0 2.12 2.14c1.88.5 9.38.5 9.38.5s7.5 0 9.38-.5a3.02 3.02 0 0 0 2.12-2.14C24 15.92 24 12 24 12s0-3.92-.5-5.81ZM9.55 15.57V8.43L15.82 12l-6.27 3.57Z"/></svg>
                            @elseif ($provider->shortName() === 'Instagram')
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor" stroke="none"/></svg>
                            @elseif ($provider->shortName() === 'Threads')
                                <span class="text-base font-bold">@</span>
                            @elseif ($provider->shortName() === 'Pinterest')
                                <span class="text-base font-bold">P</span>
                            @elseif ($provider->shortName() === 'TikTok')
                                <span class="text-base font-bold">♪</span>
                            @else
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24"><path d="M20.45 20.45h-3.56v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.34V9h3.42v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28ZM5.34 7.43a2.06 2.06 0 1 1 0-4.13 2.06 2.06 0 0 1 0 4.13ZM7.12 20.45H3.55V9h3.57v11.45Z"/></svg>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900">{{ $provider->label() }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                @if ($item['connected'] > 0)
                                    {{ __('accounts.connected') }} | {{ $item['connected'] }}
                                @else
                                    {{ __('accounts.disconnected') }}
                                @endif
                            </p>
                        </div>
                    </div>

                    @if (! $item['configured'])
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-800">
                            {{ __('accounts.credentials_missing_short', ['platform' => $provider->shortName()]) }}
                        </p>
                    @endif

                    <button
                        type="button"
                        wire:click="connect('{{ $provider->value }}')"
                        wire:loading.attr="disabled"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        {{ __('accounts.connect') }}
                    </button>
                </div>
            @endforeach
        </div>
    </section>

    <section>
        <h2 class="mb-3 text-sm font-semibold text-slate-900">{{ __('common.accounts_label') }}</h2>

        @if ($accounts->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('accounts.empty') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('accounts.empty_hint') }}</p>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($accounts as $account)
                    @php $token = $account->token; @endphp
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-semibold text-slate-600">
                                    {{ $account->initials() }}
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $account->name }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $account->provider->label() }} | {{ __('accounts.types.'.$account->account_type) }}
                                    </p>
                                </div>
                            </div>

                            <span class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset {{ $account->isConnected() ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-slate-100 text-slate-600 ring-slate-500/20' }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $account->isConnected() ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                {{ $account->isConnected() ? __('accounts.connected') : __('accounts.disconnected') }}
                            </span>
                        </div>

                        <dl class="mt-4 space-y-1.5 rounded-xl bg-slate-50 px-3.5 py-3 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500">{{ __('accounts.token_expires_at') }}</dt>
                                <dd class="font-medium {{ $account->isTokenExpired() ? 'text-rose-600' : 'text-slate-700' }}">
                                    @if ($account->token_expires_at === null)
                                        {{ __('accounts.no_expiry') }}
                                    @elseif ($account->isTokenExpired())
                                        {{ __('accounts.token_expired') }}
                                    @else
                                        {{ $account->token_expires_at->translatedFormat('j M Y') }}
                                    @endif
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500">{{ __('accounts.connected_on') }}</dt>
                                <dd class="font-medium text-slate-700">{{ $account->created_at->translatedFormat('j M Y') }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500">{{ __('common.status') }}</dt>
                                <dd class="font-medium text-slate-700">
                                    {{ $token?->isExpired() ? __('accounts.token_expired') : ($token ? __('accounts.connected') : __('accounts.no_token')) }}
                                </dd>
                            </div>
                        </dl>

                        <div class="mt-4 flex gap-2">
                            @if ($account->isConnected())
                                <button
                                    type="button"
                                    wire:click="disconnect({{ $account->id }})"
                                    wire:confirm="{{ __('accounts.disconnect_confirm') }}"
                                    wire:loading.attr="disabled"
                                    class="flex-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100 disabled:opacity-50"
                                >
                                    {{ __('accounts.disconnect') }}
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="reconnect({{ $account->id }})"
                                    wire:loading.attr="disabled"
                                    class="flex-1 rounded-xl bg-violet-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-violet-700 disabled:opacity-50"
                                >
                                    {{ __('accounts.reconnect') }}
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
