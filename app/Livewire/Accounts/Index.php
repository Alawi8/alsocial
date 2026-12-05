<?php

namespace App\Livewire\Accounts;

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Social accounts')]
class Index extends Component
{
    public function connect(string $provider): mixed
    {
        $enum = SocialProvider::tryFrom($provider);

        if ($enum === null) {
            return null;
        }

        // Real OAuth only: the controller validates credentials and starts the
        // platform handshake. No accounts are ever created without the platform.
        return $this->redirect(route('social.redirect', $enum->value));
    }

    public function disconnect(int $accountId): void
    {
        $account = SocialAccount::query()
            ->ownedBy(auth()->user())
            ->findOrFail($accountId);

        $account->token()->delete();
        $account->update(['status' => 'disconnected']);

        $this->dispatch('notify', message: __('accounts.disconnected_success'), type: 'success');
    }

    public function reconnect(int $accountId): mixed
    {
        $account = SocialAccount::query()
            ->ownedBy(auth()->user())
            ->findOrFail($accountId);

        return $this->connect($account->provider->value);
    }

    public function render()
    {
        $accounts = auth()->user()
            ->socialAccounts()
            ->with('token')
            ->orderBy('provider')
            ->orderBy('name')
            ->get();

        $providers = array_values(array_filter(
            SocialProvider::connectable(),
            fn (SocialProvider $provider) => $provider !== SocialProvider::LinkedInCompany
                || (bool) config('services.linkedin.company_enabled'),
        ));

        $available = array_map(fn (SocialProvider $provider) => [
            'provider' => $provider,
            'connected' => $accounts->where('provider', $provider)->where('status', 'connected')->count(),
            'configured' => $this->hasCredentials($provider),
        ], $providers);

        return view('livewire.accounts.index', [
            'accounts' => $accounts,
            'available' => $available,
        ]);
    }

    private function hasCredentials(SocialProvider $provider): bool
    {
        if ($provider === SocialProvider::Instagram) {
            return (bool) config('services.instagram.enabled')
                && filled(config('services.instagram.client_id'))
                && filled(config('services.instagram.client_secret'));
        }

        $driver = $provider->driver();

        return filled(config("services.{$driver}.client_id"))
            && filled(config("services.{$driver}.client_secret"));
    }
}
