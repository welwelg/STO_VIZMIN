<?php

namespace App\Actions\Roles;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class SaveRole
{
    /**
     * Create a role, or update the given one, with exactly these permissions.
     *
     * @param  list<string>  $permissions
     */
    public function handle(string $name, array $permissions, ?Role $role = null): Role
    {
        return DB::transaction(function () use ($name, $permissions, $role): Role {
            $role ??= new Role(['guard_name' => 'web']);
            $role->fill(['name' => $name])->save();

            return $role->syncPermissions($permissions);
        });
    }
}
