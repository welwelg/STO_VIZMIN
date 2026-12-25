<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('auth.admin.email');
        $password = config('auth.admin.password');

        if (! $email || ! $password) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env before seeding the admin user.');
        }

        $admin = User::firstOrNew(['email' => $email]);

        // Never reset the credentials of an account that already exists.
        if (! $admin->exists) {
            // The first account can do everything, so it follows the rules of
            // the screens.
            Validator::validate(
                ['email' => $email, 'password' => $password],
                ['email' => ['email'], 'password' => ['string', Password::default()]],
            );

            $admin->forceFill([
                'name' => config('auth.admin.name'),
                'password' => $password,
                'email_verified_at' => now(),
            ])->save();
        }

        $admin->assignRole(User::ADMIN_ROLE);
    }
}
