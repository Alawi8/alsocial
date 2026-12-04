<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Import\PostImporter;
use Illuminate\Console\Command;

class ImportPosts extends Command
{
    protected $signature = 'posts:import
        {--user= : Owner email (defaults to the first user)}
        {--limit=25 : How many posts/videos to pull per account}';

    protected $description = 'Import posts and videos that already exist on the connected platforms';

    public function handle(PostImporter $importer): int
    {
        $user = $this->option('user')
            ? User::where('email', $this->option('user'))->first()
            : User::query()->orderBy('id')->first();

        if ($user === null) {
            $this->error('No user found.');

            return self::FAILURE;
        }

        $summary = $importer->importAll($user, (int) $this->option('limit'));

        $this->info("Imported {$summary['imported']} post(s), skipped {$summary['skipped']} already known.");

        foreach ($summary['errors'] as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
