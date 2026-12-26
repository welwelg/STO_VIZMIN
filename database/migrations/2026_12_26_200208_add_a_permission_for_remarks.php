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
     * roles of a system in use as they are. Everyone but the Planner keeps
     * seeing the remarks.
     */
    public function up(): void
    {
        if (Permission::query()->where('name', PermissionName::ViewShipments)->doesntExist()) {
            return;
        }

        Permission::findOrCreate(PermissionName::ViewRemarks->value, 'web');

        Role::query()
            ->where(fn ($query) => $query
                ->where('name', User::ADMIN_ROLE)
                ->orWhereHas('permissions', fn ($query) => $query->where('name', PermissionName::ViewShipments)))
            ->where('name', '!=', 'Planner')
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo(PermissionName::ViewRemarks));
    }

    public function down(): void
    {
        Permission::query()->where('name', PermissionName::ViewRemarks)->delete();
    }
};
