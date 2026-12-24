<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function create(User $user): bool
    {
        return $user->can(PermissionName::ManageRoles);
    }

    public function update(User $user, Role $role): Response|bool
    {
        if ($role->name === User::ADMIN_ROLE) {
            return Response::deny(__('The admin role cannot be changed.'));
        }

        return $user->can(PermissionName::ManageRoles);
    }

    public function delete(User $user, Role $role): Response|bool
    {
        return $this->update($user, $role);
    }
}
