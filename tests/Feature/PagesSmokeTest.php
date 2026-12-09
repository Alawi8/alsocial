<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Settings\Index as SettingsPage;
use App\Models\Post;
use App\Models\PostAnalytics;
use App\Models\PostAnalyticsSnapshot;
use App\Models\Setting;
use App\Models\SocialAccount;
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

        foreach (['/', '/accounts', '/composer', '/calendar', '/posts', '/analytics', '/settings', '/developers'] as $uri) {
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

    public function test_linkedin_company_card_is_hidden_until_it_is_enabled(): void
    {
        $user = User::factory()->create();

        config(['services.linkedin.company_enabled' => false]);

        $this->actingAs($user)
            ->get('/accounts')
            ->assertOk()
            ->assertDontSee(__('accounts.providers.linkedin_company'));

        config(['services.linkedin.company_enabled' => true]);

        $this->actingAs($user)
            ->get('/accounts')
            ->assertOk()
            ->assertSee(__('accounts.providers.linkedin_company'));
    }

    public function test_linkedin_company_connection_is_rejected_while_disabled(): void
    {
        config([
            'services.linkedin.company_enabled' => false,
            'services.linkedin.client_id' => 'id',
            'services.linkedin.client_secret' => 'secret',
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/accounts')
            ->get('/auth/linkedin_company/redirect')
            ->assertRedirect('/accounts')
            ->assertSessionHas('error');
    }

    public function test_analytics_marks_metrics_unavailable_instead_of_showing_zero(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'linkedin_personal',
            'provider_account_id' => 'abc',
            'name' => 'Profile',
            'account_type' => 'profile',
            'status' => 'connected',
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Analytics test',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $target = $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => 'published',
            'external_post_id' => 'urn:li:share:1',
        ]);

        PostAnalytics::create([
            'post_target_id' => $target->id,
            'source' => 'error',
            'fetched_at' => now(),
            'meta' => ['error' => 'Not enough permissions'],
        ]);

        $this->actingAs($user)
            ->get('/analytics')
            ->assertOk()
            ->assertSee(__('analytics.unavailable'));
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

    public function test_settings_toggle_persists_and_disables_analytics(): void
    {
        $user = User::factory()->create();

        Livewire::test(SettingsPage::class)->call('toggle', 'features.analytics');

        $this->assertFalse(Setting::bool('features.analytics', true));

        $this->actingAs($user)->get('/analytics')->assertNotFound();
    }

    public function test_analytics_renders_advanced_sections_with_snapshot_data(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page-1',
            'name' => 'Page',
            'account_type' => 'page',
            'status' => 'connected',
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Advanced analytics',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $target = $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => 'published',
            'external_post_id' => 'page-1_1',
        ]);

        PostAnalytics::create([
            'post_target_id' => $target->id,
            'impressions' => 1000,
            'reach' => 800,
            'reactions' => 40,
            'comments' => 5,
            'shares' => 3,
            'clicks' => 12,
            'source' => 'api',
            'fetched_at' => now(),
            'meta' => ['video_views' => 0],
        ]);

        PostAnalyticsSnapshot::create([
            'post_target_id' => $target->id,
            'captured_on' => now()->toDateString(),
            'impressions' => 1000,
            'reach' => 800,
            'reactions' => 40,
            'comments' => 5,
            'shares' => 3,
            'clicks' => 12,
            'video_views' => 0,
        ]);

        $this->actingAs($user)
            ->get('/analytics')
            ->assertOk()
            ->assertSee(__('analytics.advanced'))
            ->assertSee(__('analytics.top_posts'))
            ->assertSee(__('analytics.platform_breakdown'))
            ->assertSee('Advanced analytics');
    }
}
