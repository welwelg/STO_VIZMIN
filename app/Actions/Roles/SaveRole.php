<?php

namespace App\Actions\Roles;

use App\Actions\History\RecordListChange;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class SaveRole
{
    public function __construct(private RecordListChange $recordListChange) {}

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

            $oldPermissions = $role->permissions()->pluck('name')->all();

            $role->syncPermissions($permissions);

            $this->recordListChange->handle($role, 'permissions', $oldPermissions, $permissions);

            return $role;
        });
    }
}
