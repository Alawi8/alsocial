<div class="rounded-2xl bg-white p-8 shadow-xl ring-1 ring-slate-200">
    <h1 class="text-2xl font-semibold text-slate-900">{{ __('auth.create_account') }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ __('auth.register_subtitle') }}</p>

    <form wire:submit="register" class="mt-6 space-y-4">
        <div>
            <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.name') }}</label>
            <input
                id="name"
                type="text"
                wire:model="name"
                autocomplete="name"
                autofocus
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
            >
            @error('name')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.email') }}</label>
            <input
                id="email"
                type="email"
                wire:model="email"
                autocomplete="username"
                dir="ltr"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
            >
            @error('email')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.password') }}</label>
                <input
                    id="password"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                    dir="ltr"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
                >
                @error('password')
                    <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">{{ __('auth.password_confirmation') }}</label>
                <input
                    id="password_confirmation"
                    type="password"
                    wire:model="password_confirmation"
                    autocomplete="new-password"
                    dir="ltr"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
                >
            </div>
        </div>

        <button
            type="submit"
            class="flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700 focus:outline-none focus:ring-2 focus:ring-violet-300"
            wire:loading.attr="disabled"
        >
            <span wire:loading.remove>{{ __('auth.register') }}</span>
            <span wire:loading>{{ __('common.loading') }}</span>
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        {{ __('auth.have_account') }}
        <a href="{{ route('login') }}" class="font-semibold text-violet-700 hover:underline">{{ __('auth.login') }}</a>
    </p>
</div>
