<div class="rounded-2xl bg-white p-8 shadow-xl ring-1 ring-slate-200">
    <h1 class="text-2xl font-semibold text-slate-900">{{ __('auth.welcome_back') }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ __('auth.sign_in_subtitle') }}</p>

    <form wire:submit="login" class="mt-6 space-y-4">
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.email') }}</label>
            <input
                id="email"
                type="email"
                wire:model="email"
                autocomplete="username"
                autofocus
                dir="ltr"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
            >
            @error('email')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.password') }}</label>
            <input
                id="password"
                type="password"
                wire:model="password"
                autocomplete="current-password"
                dir="ltr"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
            >
            @error('password')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" wire:model="remember" class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
            {{ __('auth.remember') }}
        </label>

        <button
            type="submit"
            class="flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700 focus:outline-none focus:ring-2 focus:ring-violet-300"
            wire:loading.attr="disabled"
        >
            <span wire:loading.remove>{{ __('auth.login') }}</span>
            <span wire:loading>{{ __('common.loading') }}</span>
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        {{ __('auth.no_account') }}
        <a href="{{ route('register') }}" class="font-semibold text-violet-700 hover:underline">{{ __('auth.register') }}</a>
    </p>

    @if (app()->environment('local'))
        <div class="mt-6 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-xs text-slate-500">
            <span class="font-semibold text-slate-700">{{ __('common.test_account') }}:</span>
            demo@alsocial.test / password
        </div>
    @endif
</div>
