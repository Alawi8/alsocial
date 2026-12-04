<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the roles and one local account. No social accounts or posts are
     * seeded: every connection must come from the real platform OAuth flow.
     */
    public function run(): void
    {
        foreach (['super-admin', 'member'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $user = User::updateOrCreate(
            ['email' => 'demo@alsocial.test'],
            [
                'name' => 'AlSocial Owner',
                'password' => Hash::make('password'),
                'locale' => 'ar',
                'email_verified_at' => now(),
            ],
        );

        $user->syncRoles(['member']);
    }
}
