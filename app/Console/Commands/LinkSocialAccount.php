<?php

namespace App\Console\Commands;

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Development helper: attach a manually obtained access token (for example a
 * Page token from the Graph API Explorer) to test the real publishing API
 * before the OAuth app review is finished.
 */
class LinkSocialAccount extends Command
{
    protected $signature = 'social:link
        {provider : facebook, linkedin_personal or linkedin_company}
        {account-id : Page id, organization id or LinkedIn member sub}
        {name : Display name}
        {--token= : Access token (prompted when omitted)}
        {--user= : Owner email (defaults to the first user)}
        {--type= : page|profile|organization (defaults per provider)}
        {--days= : Token lifetime in days (omit for a non-expiring page token)}';

    protected $description = 'Attach a real platform access token to an account for API testing';

    public function handle(): int
    {
        $provider = SocialProvider::tryFrom((string) $this->argument('provider'));

        if ($provider === null) {
            $this->error('Unknown provider. Use one of: '.implode(', ', SocialProvider::values()));

            return self::FAILURE;
        }

        $user = $this->resolveUser();

        if ($user === null) {
            $this->error('No matching user. Create one with `php artisan db:seed` first.');

            return self::FAILURE;
        }

        $token = $this->option('token') ?: $this->secret('Access token');

        if (blank($token)) {
            $this->error('An access token is required.');

            return self::FAILURE;
        }

        $days = $this->option('days');
        $expiresAt = $days !== null ? now()->addDays((int) $days) : null;

        $account = SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_account_id' => (string) $this->argument('account-id'),
            ],
            [
                'name' => (string) $this->argument('name'),
                'username' => null,
                'avatar_url' => null,
                'account_type' => $this->option('type') ?: $provider->accountType(),
                'status' => 'connected',
                'token_expires_at' => $expiresAt,
                'meta' => ['connected_via' => 'manual'],
            ],
        );

        $account->token()->create([
            'access_token' => $token,
            'refresh_token' => null,
            'token_type' => 'Bearer',
            'scopes' => ['manual'],
            'expires_at' => $expiresAt,
            'refreshed_at' => now(),
        ]);

        $this->info("Linked {$provider->label()} account [{$account->name}] for {$user->email}.");
        $this->line('Account id: '.$account->id.' — use it in the composer to test a real publish.');

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $email = $this->option('user');

        return $email !== null
            ? User::where('email', $email)->first()
            : User::query()->orderBy('id')->first();
    }
}
