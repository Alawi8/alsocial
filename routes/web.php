<?php

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\SocialAuthController;
use App\Livewire\Accounts\Index as AccountsIndex;
use App\Livewire\Analytics\Index as AnalyticsIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Calendar\Index as CalendarIndex;
use App\Livewire\Dashboard;
use App\Livewire\Developers\Index as DevelopersIndex;
use App\Livewire\Posts\Composer;
use App\Livewire\Posts\Index as PostsIndex;
use App\Livewire\Settings\Index as SettingsIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/home', fn () => redirect('/'));

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::middleware('auth')->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/accounts', AccountsIndex::class)->name('accounts.index');
    Route::get('/composer/{post?}', Composer::class)->name('composer');
    Route::get('/calendar', CalendarIndex::class)->name('calendar.index');
    Route::get('/posts', PostsIndex::class)->name('posts.index');
    Route::get('/analytics', AnalyticsIndex::class)->name('analytics.index');
    Route::get('/settings', SettingsIndex::class)->name('settings.index');
    Route::get('/developers', DevelopersIndex::class)->name('developers.index');

    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
    Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');
});
