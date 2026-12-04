<?php

namespace Tests\Feature;

use App\Enums\PostStatus;
use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishing\PublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishingFlowTest extends TestCase
{
    use RefreshDatabase;

    private function facebookAccount(User $user): SocialAccount
    {
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => '1029384756',
            'name' => 'Test Page',
            'account_type' => 'page',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'page-token',
            'token_type' => 'Bearer',
            'expires_at' => null,
        ]);

        return $account;
    }

    private function draftPost(User $user, string $caption = 'Hello from AlSocial'): Post
    {
        return Post::create([
            'user_id' => $user->id,
            'caption' => $caption,
            'status' => PostStatus::Draft,
            'timezone' => 'UTC',
        ]);
    }

    public function test_a_post_is_published_to_each_selected_account(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '1029384756_999'], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);
        $post = $this->draftPost($user);

        app(PublishingService::class)->syncTargets($post, [$account->id]);
        $count = app(PublishingService::class)->publishNow($post);

        $post->refresh();
        $target = $post->targets()->first();

        $this->assertSame(1, $count);
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame(PublishStatus::Published, $target->status);
        $this->assertSame('1029384756_999', $target->external_post_id);
        $this->assertDatabaseHas('publishing_logs', [
            'post_target_id' => $target->id,
            'status' => 'published',
            'http_status' => 200,
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/1029384756/feed')
            && $request['message'] === 'Hello from AlSocial'
            && $request['access_token'] === 'page-token');
    }

    public function test_scheduled_post_is_dispatched_when_due(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '1029384756_1000'], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);

        $post = $this->draftPost($user, 'Scheduled content');
        $post->update([
            'status' => PostStatus::Scheduled,
            'scheduled_at' => now()->subMinute(),
        ]);

        $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => PublishStatus::Pending,
        ]);

        $this->artisan('posts:publish-due')->assertSuccessful();

        $post->refresh();

        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame('1029384756_1000', $post->targets->first()->external_post_id);
    }

    public function test_expired_token_fails_the_target_without_calling_the_api(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);
        $account->token()->update(['expires_at' => now()->subDay()]);

        $post = $this->draftPost($user);
        app(PublishingService::class)->syncTargets($post, [$account->id]);
        app(PublishingService::class)->publishNow($post);

        $post->refresh();
        $target = $post->targets()->first();

        $this->assertSame(PostStatus::Failed, $post->status);
        $this->assertSame(PublishStatus::Failed, $target->status);
        $this->assertSame(
            __('posts.errors.token_expired', ['account' => $account->name]),
            $target->error_message,
        );
        Http::assertNothingSent();
    }

    public function test_platform_errors_are_stored_on_the_target(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => '(#10) Permission denied'],
            ], 403),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);
        $post = $this->draftPost($user);

        app(PublishingService::class)->syncTargets($post, [$account->id]);
        app(PublishingService::class)->publishNow($post);

        $target = $post->fresh()->targets()->first();

        $this->assertSame(PublishStatus::Failed, $target->status);
        $this->assertStringContainsString('Permission denied', (string) $target->error_message);
        $this->assertDatabaseHas('publishing_logs', [
            'post_target_id' => $target->id,
            'status' => 'failed',
            'http_status' => 403,
        ]);
    }

    public function test_retry_resets_a_failed_target(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '1029384756_retry'], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);
        $post = $this->draftPost($user);

        $target = PostTarget::create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'status' => PublishStatus::Failed,
            'attempts' => 1,
            'error_message' => 'temporary failure',
        ]);

        app(PublishingService::class)->retry($target);

        $target->refresh();

        $this->assertSame(PublishStatus::Published, $target->status);
        $this->assertSame('1029384756_retry', $target->external_post_id);
    }
}
