<?php

namespace Tests\Feature;

use App\Enums\PublishStatus;
use App\Livewire\Posts\Index as PostsIndex;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Import\PostImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ImportAndBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function facebookAccount(User $user): SocialAccount
    {
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => '999',
            'name' => 'Import Page',
            'account_type' => 'page',
            'status' => 'connected',
        ]);

        $account->token()->create([
            'access_token' => 'token',
            'token_type' => 'Bearer',
            'expires_at' => null,
        ]);

        return $account;
    }

    public function test_previous_facebook_posts_are_imported_once(): void
    {
        Http::fake([
            'graph.facebook.com/*/posts*' => Http::response([
                'data' => [
                    [
                        'id' => '999_1',
                        'message' => 'Old post one',
                        'created_time' => '2026-01-01T10:00:00+0000',
                        'permalink_url' => 'https://facebook.com/999_1',
                    ],
                    [
                        'id' => '999_2',
                        'message' => 'Old post two',
                        'created_time' => '2026-01-02T10:00:00+0000',
                        'permalink_url' => 'https://facebook.com/999_2',
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $this->facebookAccount($user);

        $summary = app(PostImporter::class)->importAll($user);

        $this->assertSame(2, $summary['imported']);
        $this->assertSame(0, $summary['skipped']);
        $this->assertSame(2, Post::where('user_id', $user->id)->count());

        $second = app(PostImporter::class)->importAll($user);

        $this->assertSame(0, $second['imported']);
        $this->assertSame(2, $second['skipped']);
    }

    public function test_delete_removes_the_post_from_the_platform_and_locally(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['success' => true], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);

        $post = Post::create([
            'user_id' => $user->id,
            'caption' => 'Delete me',
            'status' => 'published',
            'timezone' => 'UTC',
        ]);

        $post->targets()->create([
            'social_account_id' => $account->id,
            'status' => PublishStatus::Published,
            'external_post_id' => '999_77',
        ]);

        $this->actingAs($user);

        Livewire::test(PostsIndex::class)
            ->call('delete', $post->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '999_77'));
    }

    public function test_bulk_delete_removes_selected_posts(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['success' => true], 200),
        ]);

        $user = User::factory()->create();
        $account = $this->facebookAccount($user);

        $posts = collect(range(1, 3))->map(function (int $i) use ($user, $account) {
            $post = Post::create([
                'user_id' => $user->id,
                'caption' => 'Post '.$i,
                'status' => 'published',
                'timezone' => 'UTC',
            ]);

            $post->targets()->create([
                'social_account_id' => $account->id,
                'status' => PublishStatus::Published,
                'external_post_id' => '999_'.$i,
            ]);

            return $post;
        });

        $this->actingAs($user);

        Livewire::test(PostsIndex::class)
            ->set('selected', $posts->pluck('id')->all())
            ->call('bulkDelete');

        foreach ($posts as $post) {
            $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        }

        $this->assertSame(0, PostTarget::whereIn('post_id', $posts->pluck('id'))->count());
    }
}
