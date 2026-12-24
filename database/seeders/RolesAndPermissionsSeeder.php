<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permissions granted to each role. Safe to extend and re-run.
     *
     * @var array<string, list<string>>
     */
    private const ROLES = [
        'admin' => ['manage users', 'manage roles'],
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (self::ROLES as $roleName => $permissions) {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            Role::findOrCreate($roleName, 'web')->givePermissionTo($permissions);
        }

        // DatabaseSeeder mutes model events, so the cache is not cleared for us.
        $registrar->forgetCachedPermissions();
    }
}
