<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\SapImport;
use App\Models\User;

/**
 * A SAP file holds the STOs of every branch, so it also needs the permission to
 * see them all.
 */
class SapImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->create($user);
    }

    public function view(User $user, SapImport $sapImport): bool
    {
        return $this->create($user);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::ImportSap) && $user->can(PermissionName::ViewAllBranches);
    }

    public function update(User $user, SapImport $sapImport): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, SapImport $sapImport): bool
    {
        return $this->create($user);
    }
}
