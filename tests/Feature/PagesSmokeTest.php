<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_login_and_register_screens_render(): void
    {
        $this->get('/login')->assertOk()->assertSee(__('auth.welcome_back'));
        $this->get('/register')->assertOk()->assertSee(__('auth.create_account'));
    }

    public function test_every_authenticated_screen_renders(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'demo@alsocial.test')->firstOrFail();

        foreach (['/', '/accounts', '/composer', '/calendar', '/posts', '/analytics'] as $uri) {
            $this->actingAs($user)->get($uri)->assertOk();
        }
    }

    public function test_accounts_page_explains_when_platform_credentials_are_missing(): void
    {
        config([
            'services.facebook.client_id' => null,
            'services.facebook.client_secret' => null,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/accounts')
            ->assertOk()
            ->assertSee(__('accounts.credentials_missing_short', ['platform' => 'Facebook']));
    }

    public function test_demo_user_can_sign_in_with_valid_credentials(): void
    {
        $this->seed(DatabaseSeeder::class);

        Livewire::test(Login::class)
            ->set('email', 'demo@alsocial.test')
            ->set('password', 'password')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);

        Livewire::test(Login::class)
            ->set('email', 'demo@alsocial.test')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_locale_can_be_switched_to_english(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'demo@alsocial.test')->firstOrFail();

        $this->actingAs($user)
            ->from('/')
            ->post('/locale/en')
            ->assertRedirect('/');

        $this->assertSame('en', session('locale'));

        $this->app->setLocale('en');

        $this->actingAs($user)->get('/')->assertOk()->assertSee(__('dashboard.title'));
    }
}
