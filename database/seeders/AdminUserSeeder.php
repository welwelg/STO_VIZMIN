<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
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
            $admin->forceFill([
                'name' => config('auth.admin.name'),
                'password' => $password,
                'email_verified_at' => now(),
            ])->save();
        }

        $admin->assignRole(User::ADMIN_ROLE);
    }
}
