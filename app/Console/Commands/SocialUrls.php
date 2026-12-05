<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

class SocialUrls extends Command
{
    protected $signature = 'social:urls';

    protected $description = 'Show the exact OAuth callback URLs to register with each platform';

    public function handle(): int
    {
        $this->line('APP_URL: '.config('app.url'));
        $this->newLine();

        $this->info('Facebook');
        $this->line('  '.$this->callbackUrl('facebook'));
        $this->line('  scopes: '.implode(', ', (array) config('services.facebook.scopes')));
        $this->newLine();

        $this->info('LinkedIn — personal profile');
        $this->line('  '.$this->callbackUrl('linkedin_personal'));
        $this->newLine();

        $this->info('LinkedIn — company page');
        $this->line('  '.$this->callbackUrl('linkedin_company'));
        $this->line('  scopes: '.implode(', ', (array) config('services.linkedin.scopes')));
        $this->newLine();

        $this->info('YouTube (Google Cloud OAuth client)');
        $this->line('  '.$this->callbackUrl('youtube'));
        $this->line('  scopes: '.implode(', ', (array) config('services.youtube.scopes')));
        $this->newLine();

        $this->info('Instagram (Instagram Login)');
        $this->line('  '.$this->callbackUrl('instagram'));
        $this->line('  scopes: '.implode(', ', (array) config('services.instagram.scopes')));
        $this->newLine();

        $this->info('Threads (Meta)');
        $this->line('  '.$this->callbackUrl('threads'));
        $this->line('  scopes: '.implode(', ', (array) config('services.threads.scopes')));
        $this->newLine();

        $this->info('TikTok');
        $this->line('  '.$this->callbackUrl('tiktok'));
        $this->line('  scopes: '.implode(', ', (array) config('services.tiktok.scopes')));
        $this->newLine();

        $this->info('Pinterest');
        $this->line('  '.$this->callbackUrl('pinterest'));
        $this->line('  scopes: '.implode(', ', (array) config('services.pinterest.scopes')));
        $this->newLine();

        $this->comment('Register these values exactly (same scheme, host, port and path, no trailing slash).');

        return self::SUCCESS;
    }

    private function callbackUrl(string $provider): string
    {
        $configured = match ($provider) {
            'linkedin_personal' => config('services.linkedin.redirect'),
            'linkedin_company' => config('services.linkedin.redirect_company'),
            'facebook' => config('services.facebook.redirect'),
            'youtube' => config('services.youtube.redirect'),
            'threads' => config('services.threads.redirect'),
            'pinterest' => config('services.pinterest.redirect'),
            'tiktok' => config('services.tiktok.redirect'),
            'instagram' => config('services.instagram.redirect'),
            default => null,
        };

        if (filled($configured)) {
            return (string) $configured;
        }

        return Route::has('social.callback')
            ? route('social.callback', $provider)
            : url('/auth/'.$provider.'/callback');
    }
}
