<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishing\ProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewProvidersTest extends TestCase
{
    use RefreshDatabase;

    private function account(User $user, string $provider, array $meta = []): SocialAccount
    {
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_account_id' => '12345',
            'name' => ucfirst($provider),
            'account_type' => 'profile',
            'status' => 'connected',
            'meta' => $meta,
        ]);

        $account->token()->create([
            'access_token' => 'token',
            'token_type' => 'Bearer',
            'expires_at' => null,
        ]);

        return $account;
    }

    private function postWithImage(User $user, string $caption = 'Hello'): Post
    {
        $post = Post::create([
            'user_id' => $user->id,
            'caption' => $caption,
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        PostMedia::create([
            'post_id' => $post->id,
            'disk' => 'public',
            'path' => 'posts/1/image.jpg',
            'type' => 'image',
            'mime_type' => 'image/jpeg',
            'size' => 10,
        ]);

        return $post;
    }

    public function test_instagram_publishes_an_image_post(): void
    {
        Http::fake([
            'graph.instagram.com/*/media_publish*' => Http::response(['id' => 'ig-media-1'], 200),
            'graph.instagram.com/*/media' => Http::response(['id' => 'container-1'], 200),
            'graph.instagram.com/*' => Http::response(['permalink' => 'https://instagram.com/p/abc'], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->account($user, 'instagram');
        $post = $this->postWithImage($user);

        $result = app(ProviderManager::class)->forAccount($account)->publish($post, $account);

        $this->assertTrue($result->ok, (string) $result->error);
        $this->assertSame('ig-media-1', $result->externalId);
        $this->assertSame('https://instagram.com/p/abc', $result->url);
    }

    public function test_threads_publishes_a_text_post(): void
    {
        Http::fake([
            'graph.threads.net/*/threads_publish*' => Http::response(['id' => 'thread-1'], 200),
            'graph.threads.net/*/threads' => Http::response(['id' => 'container-1'], 200),
            'graph.threads.net/*' => Http::response(['permalink' => 'https://threads.net/p/1'], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->account($user, 'threads');

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Threads post',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        $result = app(ProviderManager::class)->forAccount($account)->publish($post, $account);

        $this->assertTrue($result->ok, (string) $result->error);
        $this->assertSame('thread-1', $result->externalId);
    }

    public function test_pinterest_publishes_a_pin_to_the_linked_board(): void
    {
        Http::fake([
            'api.pinterest.com/v5/pins*' => Http::response(['id' => 'pin-1'], 201),
        ]);

        $user = User::factory()->create();
        $account = $this->account($user, 'pinterest', ['board_id' => 'board-9']);
        $post = $this->postWithImage($user, 'Pin caption');

        $result = app(ProviderManager::class)->forAccount($account)->publish($post, $account);

        $this->assertTrue($result->ok, (string) $result->error);
        $this->assertSame('pin-1', $result->externalId);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.pinterest.com/v5/pins'
            && $request['board_id'] === 'board-9');
    }

    public function test_instagram_validation_requires_media(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'instagram');

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Text only',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        $errors = app(ProviderManager::class)->forAccount($account)->validate($post, $account);

        $this->assertNotEmpty($errors);
    }

    public function test_tiktok_publishes_a_video_through_the_content_posting_api(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/5/clip.mp4', str_repeat('a', 1024));

        Http::fake([
            'open.tiktokapis.com/*video/init*' => Http::response([
                'data' => ['publish_id' => 'pub-1', 'upload_url' => 'https://upload.tiktok.test/v'],
                'error' => ['code' => 'ok'],
            ], 200),
            'upload.tiktok.test/*' => Http::response('', 201),
            'open.tiktokapis.com/*status/fetch*' => Http::response([
                'data' => ['status' => 'PUBLISH_COMPLETE'],
            ], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->account($user, 'tiktok');
        $account->token()->update(['expires_at' => now()->addDay()]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'TikTok clip',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        PostMedia::create([
            'post_id' => $post->id,
            'disk' => 'public',
            'path' => 'posts/5/clip.mp4',
            'type' => 'video',
            'mime_type' => 'video/mp4',
            'size' => 1024,
        ]);

        $result = app(ProviderManager::class)->forAccount($account)->publish($post->fresh('media'), $account);

        $this->assertTrue($result->ok, (string) $result->error);
        $this->assertSame('pub-1', $result->externalId);
    }

    public function test_tiktok_validation_requires_a_video(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'tiktok');

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'No video',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        $errors = app(ProviderManager::class)->forAccount($account)->validate($post, $account);

        $this->assertNotEmpty($errors);
    }
}
