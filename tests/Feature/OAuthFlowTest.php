<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_facebook_redirect_requests_only_page_scopes(): void
    {
        config([
            'services.facebook.client_id' => 'app-id',
            'services.facebook.client_secret' => 'app-secret',
            'services.facebook.redirect' => 'https://example.test/auth/facebook/callback',
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/auth/facebook/redirect');

        $response->assertRedirect();

        $location = urldecode((string) $response->headers->get('Location'));

        $this->assertStringContainsString('facebook.com', $location);
        $this->assertStringContainsString('pages_show_list', $location);
        $this->assertStringContainsString('pages_read_engagement', $location);
        $this->assertStringNotContainsString('scope=email', $location);
    }

    public function test_connecting_without_credentials_returns_a_clear_error(): void
    {
        config([
            'services.facebook.client_id' => null,
            'services.facebook.client_secret' => null,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/accounts')
            ->get('/auth/facebook/redirect')
            ->assertRedirect('/accounts')
            ->assertSessionHas('error');
    }

    public function test_linkedin_redirect_uses_the_openid_authorization_endpoint(): void
    {
        config([
            'services.linkedin.client_id' => 'linkedin-id',
            'services.linkedin.client_secret' => 'linkedin-secret',
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/auth/linkedin_personal/redirect');

        $response->assertRedirect();

        $location = urldecode((string) $response->headers->get('Location'));

        $this->assertStringContainsString('linkedin.com/oauth/v2/authorization', $location);
        $this->assertStringContainsString('w_member_social', $location);
        $this->assertStringNotContainsString('r_liteprofile', $location);
        $this->assertNotEmpty(session('linkedin_oauth_state'));
    }

    public function test_linkedin_callback_exchanges_the_code_and_stores_the_account(): void
    {
        config([
            'services.linkedin.client_id' => 'linkedin-id',
            'services.linkedin.client_secret' => 'linkedin-secret',
        ]);

        Http::fake([
            'linkedin.com/oauth/v2/accessToken' => Http::response([
                'access_token' => 'linkedin-access-token',
                'expires_in' => 5184000,
            ], 200),
            'api.linkedin.com/v2/userinfo' => Http::response([
                'sub' => 'AbC123',
                'name' => 'Sara Alotaibi',
                'picture' => 'https://media.linkedin.test/photo.jpg',
            ], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/auth/linkedin_personal/redirect');
        $state = session('linkedin_oauth_state');

        $response = $this->actingAs($user)->get('/auth/linkedin_personal/callback?code=abc&state='.$state);

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'linkedin_personal',
            'provider_account_id' => 'AbC123',
            'name' => 'Sara Alotaibi',
        ]);

        $account = SocialAccount::where('provider_account_id', 'AbC123')->firstOrFail();

        $this->assertSame('linkedin-access-token', $account->token->access_token);
    }

    public function test_linkedin_callback_rejects_an_invalid_state(): void
    {
        config([
            'services.linkedin.client_id' => 'linkedin-id',
            'services.linkedin.client_secret' => 'linkedin-secret',
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/auth/linkedin_personal/redirect');

        $this->actingAs($user)
            ->get('/auth/linkedin_personal/callback?code=abc&state=wrong')
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');
    }
}
