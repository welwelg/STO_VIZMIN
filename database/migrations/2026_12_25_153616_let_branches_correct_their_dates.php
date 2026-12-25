<?php

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    /**
     * A new system gets this from RolesAndPermissionsSeeder, which leaves the
     * roles of a system in use as they are.
     */
    public function up(): void
    {
        if (Permission::query()->where('name', PermissionName::CorrectArrivals)->doesntExist()) {
            return;
        }

        Permission::findOrCreate(PermissionName::ManageDelivered->value, 'web');

        Role::query()->where('name', User::ADMIN_ROLE)->first()?->givePermissionTo(PermissionName::ManageDelivered);
        Role::query()->where('name', 'Branch')->first()?->givePermissionTo(PermissionName::CorrectArrivals);
    }

    public function down(): void
    {
        Role::query()->where('name', 'Branch')->first()?->revokePermissionTo(PermissionName::CorrectArrivals);
        Permission::query()->where('name', PermissionName::ManageDelivered)->delete();
    }
};
