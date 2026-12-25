<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ReplenImport;
use App\Models\User;

/**
 * A file adds STOs and containers and holds every branch, so it needs the
 * permissions for all three.
 */
class ReplenImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->create($user);
    }

    public function view(User $user, ReplenImport $replen): bool
    {
        return $this->create($user);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::ManageStos)
            && $user->can(PermissionName::ManageShipments)
            && $user->can(PermissionName::ViewAllBranches);
    }

    public function import(User $user, ReplenImport $replen): bool
    {
        return $this->create($user);
    }

    /**
     * What was imported stays, as the record of where the STOs came from.
     */
    public function delete(User $user, ReplenImport $replen): bool
    {
        return $this->create($user) && $replen->imported_at === null;
    }
}
