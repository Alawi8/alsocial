<?php

namespace App\Console\Commands;

use App\Services\Publishing\PublishingService;
use Illuminate\Console\Command;

class PublishScheduledPosts extends Command
{
    protected $signature = 'posts:publish-due';

    protected $description = 'Dispatch publishing jobs for every scheduled post that is due';

    public function handle(PublishingService $publishing): int
    {
        $count = $publishing->dispatchDuePosts();

        $this->info($count === 0
            ? 'No posts are due for publishing.'
            : "{$count} scheduled post(s) queued for publishing.");

        return self::SUCCESS;
    }
}
