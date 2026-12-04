<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? $title.' — ' : '' }}{{ __('common.app_name') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 font-sans text-slate-900 antialiased">

<div class="grid min-h-screen lg:grid-cols-2">

    <!-- Brand panel -->
    <div class="relative hidden overflow-hidden bg-gradient-to-br from-violet-700 via-indigo-800 to-slate-950 p-12 text-white lg:flex lg:flex-col lg:justify-between">
        <div class="absolute -top-24 -end-24 h-72 w-72 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -bottom-32 -start-16 h-80 w-80 rounded-full bg-violet-400/20 blur-3xl"></div>

        <div class="relative flex items-center gap-3">
            <span class="grid h-11 w-11 place-items-center rounded-2xl bg-white/15 text-lg font-bold">A</span>
            <div>
                <p class="text-lg font-semibold">{{ __('common.app_name') }}</p>
                <p class="text-xs text-white/70">{{ __('common.tagline') }}</p>
            </div>
        </div>

        <div class="relative max-w-md space-y-6">
            <h1 class="text-3xl font-semibold leading-snug">{{ __('auth.register_subtitle') }}</h1>
            <ul class="space-y-3 text-sm text-white/80">
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-white/15">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    </span>
                    {{ __('accounts.subtitle') }}
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-white/15">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    </span>
                    {{ __('calendar.subtitle') }}
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-white/15">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    </span>
                    {{ __('analytics.subtitle') }}
                </li>
            </ul>
        </div>

        <p class="relative text-xs text-white/50">© {{ now()->year }} {{ __('common.app_name') }}</p>
    </div>

    <!-- Form panel -->
    <div class="flex flex-col justify-center bg-slate-100 px-6 py-12 sm:px-12">
        <div class="mx-auto w-full max-w-md">
            <div class="mb-8 flex items-center justify-between lg:hidden">
                <div class="flex items-center gap-2">
                    <span class="grid h-9 w-9 place-items-center rounded-xl bg-violet-600 text-sm font-bold text-white">A</span>
                    <span class="font-semibold">{{ __('common.app_name') }}</span>
                </div>
            </div>

            <div class="mb-6 flex justify-end">
                <form method="POST" action="{{ route('locale.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m10.5 21 5.25-11.25L21 21m-9-3h7.5M3 5.621a48.474 48.474 0 0 1 6-.371m0 0c1.12 0 2.233.038 3.334.114M9 5.25V3m3.334 2.364C11.176 10.658 7.69 15.08 3 17.502m9.334-12.138c.896.061 1.785.147 2.666.257m-4.589 8.495a18.023 18.023 0 0 1-3.827-5.802"/></svg>
                        {{ app()->getLocale() === 'ar' ? __('common.english') : __('common.arabic') }}
                    </button>
                </form>
            </div>

            {{ $slot }}
        </div>
    </div>
</div>

</body>
</html>
