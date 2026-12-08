<?php

namespace Tests\Feature;

use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishing\ProviderManager;
use App\Services\Publishing\PublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProviderHttpTest extends TestCase
{
    use RefreshDatabase;

    private function linkedInAccount(User $user): SocialAccount
    {
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'linkedin_company',
            'provider_account_id' => '778899',
            'name' => 'Company Page',
            'account_type' => 'organization',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'linkedin-token',
            'token_type' => 'Bearer',
            'expires_at' => now()->addDays(30),
        ]);

        return $account;
    }

    public function test_linkedin_publishes_an_image_post_through_the_upload_flow(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/1/photo.jpg', 'binary-image');

        Http::fake([
            'api.linkedin.com/rest/images*' => Http::response([
                'value' => [
                    'uploadUrl' => 'https://upload.linkedin.test/abc',
                    'image' => 'urn:li:image:C4E22AQ',
                ],
            ], 200),
            'upload.linkedin.test/*' => Http::response('', 200),
            'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:7123456']),
        ]);

        $user = User::factory()->create();
        $account = $this->linkedInAccount($user);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Company update',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        PostMedia::create([
            'post_id' => $post->id,
            'disk' => 'public',
            'path' => 'posts/1/photo.jpg',
            'type' => 'image',
            'mime_type' => 'image/jpeg',
            'size' => 12,
        ]);

        app(PublishingService::class)->syncTargets($post, [$account->id]);
        app(PublishingService::class)->publishNow($post);

        $target = $post->fresh()->targets()->first();

        $this->assertSame(PublishStatus::Published, $target->status);
        $this->assertSame('urn:li:share:7123456', $target->external_post_id);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.linkedin.com/rest/posts'
            && $request['author'] === 'urn:li:organization:778899'
            && $request['content']['media']['id'] === 'urn:li:image:C4E22AQ');
    }

    public function test_facebook_uploads_multiple_images_then_attaches_them_to_a_feed_post(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/1/a.jpg', 'a');
        Storage::disk('public')->put('posts/1/b.jpg', 'b');

        Http::fake([
            'graph.facebook.com/*/photos' => Http::sequence()
                ->push(['id' => 'photo-1'], 200)
                ->push(['id' => 'photo-2'], 200),
            'graph.facebook.com/*/feed' => Http::response(['id' => '1029384756_555'], 200),
        ]);

        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => '1029384756',
            'name' => 'Page',
            'account_type' => 'page',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'page-token',
            'token_type' => 'Bearer',
            'expires_at' => null,
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Two photos',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        foreach (['posts/1/a.jpg', 'posts/1/b.jpg'] as $path) {
            PostMedia::create([
                'post_id' => $post->id,
                'disk' => 'public',
                'path' => $path,
                'type' => 'image',
                'mime_type' => 'image/jpeg',
                'size' => 1,
            ]);
        }

        app(PublishingService::class)->syncTargets($post, [$account->id]);
        app(PublishingService::class)->publishNow($post);

        $target = $post->fresh()->targets()->first();

        $this->assertSame(PublishStatus::Published, $target->status);
        $this->assertSame('1029384756_555', $target->external_post_id);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/feed')
            && $request['attached_media[0][media_fbid]'] === 'photo-1'
            && $request['attached_media[1][media_fbid]'] === 'photo-2');
    }

    public function test_linkedin_publishes_a_video_through_the_chunked_upload_flow(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/9/clip.mp4', str_repeat('a', 20));

        Http::fake([
            'api.linkedin.com/rest/videos?action=initializeUpload*' => Http::response([
                'value' => [
                    'video' => 'urn:li:video:C4E22AQ123',
                    'uploadToken' => 'upload-token',
                    'uploadInstructions' => [
                        ['uploadUrl' => 'https://upload.linkedin.test/video', 'firstByte' => 0, 'lastByte' => 19],
                    ],
                ],
            ], 200),
            'upload.linkedin.test/*' => Http::response('', 200, ['ETag' => '"part-1"']),
            'api.linkedin.com/rest/videos?action=finalizeUpload*' => Http::response([], 200),
            'api.linkedin.com/rest/videos/urn*' => Http::response(['status' => 'AVAILABLE'], 200),
            'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:999']),
        ]);

        $user = User::factory()->create();
        $account = $this->linkedInAccount($user);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Video post',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        PostMedia::create([
            'post_id' => $post->id,
            'disk' => 'public',
            'path' => 'posts/9/clip.mp4',
            'type' => 'video',
            'mime_type' => 'video/mp4',
            'size' => 20,
        ]);

        app(PublishingService::class)->syncTargets($post, [$account->id]);
        app(PublishingService::class)->publishNow($post);

        $target = $post->fresh()->targets()->first();

        $this->assertSame(PublishStatus::Published, $target->status);
        $this->assertSame('urn:li:share:999', $target->external_post_id);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.linkedin.com/rest/posts'
            && $request['content']['media']['id'] === 'urn:li:video:C4E22AQ123');
    }

    public function test_delete_removes_a_published_facebook_post_from_the_platform(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['success' => true], 200),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => '111',
            'name' => 'Page',
            'account_type' => 'page',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'token',
            'token_type' => 'Bearer',
            'expires_at' => null,
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'To delete',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $target = $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => PublishStatus::Published,
            'external_post_id' => '111_222',
        ]);

        $result = app(PublishingService::class)->deleteFromPlatform($target);

        $this->assertTrue($result['ok']);
        $this->assertNotNull($target->fresh()->meta['deleted_remotely_at'] ?? null);
        $this->assertDatabaseHas('publishing_logs', ['post_target_id' => $target->id, 'http_status' => 200]);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '111_222'));
    }

    public function test_delete_reports_failure_without_touching_the_local_record(): void
    {
        Http::fake([
            'api.linkedin.com/*' => Http::response(['message' => 'Not enough permissions'], 403),
        ]);

        $user = User::factory()->create();
        $account = $this->linkedInAccount($user);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'LinkedIn delete',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $target = $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => PublishStatus::Published,
            'external_post_id' => 'urn:li:share:1',
        ]);

        $result = app(PublishingService::class)->deleteFromPlatform($target);

        $this->assertFalse($result['ok']);
        $this->assertSame(403, $result['http']);
        $this->assertNull($target->fresh()->meta['deleted_remotely_at'] ?? null);
    }

    public function test_linkedin_company_metrics_use_share_statistics(): void
    {
        Http::fake([
            'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
                'elements' => [[
                    'totalShareStatistics' => [
                        'impressionCount' => 1200,
                        'uniqueImpressionsCount' => 900,
                        'clickCount' => 40,
                        'likeCount' => 55,
                        'commentCount' => 7,
                        'shareCount' => 3,
                        'engagement' => 0.08,
                    ],
                ]],
            ], 200),
        ]);

        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'linkedin_company',
            'provider_account_id' => '123456',
            'name' => 'Company',
            'account_type' => 'organization',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'token',
            'token_type' => 'Bearer',
            'expires_at' => now()->addDay(),
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Analytics',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $target = $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => 'published',
            'external_post_id' => 'urn:li:share:9',
        ]);

        $metrics = app(ProviderManager::class)->forAccount($account)->fetchMetrics($target);

        $this->assertSame('api', $metrics['source']);
        $this->assertSame(1200, $metrics['impressions']);
        $this->assertSame(900, $metrics['reach']);
        $this->assertSame(55, $metrics['reactions']);
        $this->assertSame(7, $metrics['comments']);
        $this->assertSame(3, $metrics['shares']);
        $this->assertSame(40, $metrics['clicks']);
    }
}
