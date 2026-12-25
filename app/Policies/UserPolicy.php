<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function create(User $user): bool
    {
        return $user->can(PermissionName::ManageUsers);
    }

    /**
     * Whoever can change a password can log in as that person, so accounts that
     * control roles, admins included, are only for those who control roles too.
     */
    public function update(User $user, User $target): bool
    {
        return $user->can(PermissionName::ManageUsers)
            && ($user->can(PermissionName::ManageRoles)
                || ! ($target->isAdmin() || $target->can(PermissionName::ManageRoles)));
    }

    public function delete(User $user, User $target): Response|bool
    {
        if ($user->is($target)) {
            return Response::deny(__('You cannot delete your own account here.'));
        }

        return $this->update($user, $target);
    }
}
