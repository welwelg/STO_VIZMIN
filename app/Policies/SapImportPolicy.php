<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\SapImportStatus;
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

    /**
     * Save values from the file. It changes the same things as the STO and
     * container pages, so it needs the same permissions.
     */
    public function confirm(User $user, SapImport $sapImport): bool
    {
        return $this->create($user)
            && $user->can(PermissionName::ManageShipments)
            && $user->can(PermissionName::ManageStos);
    }

    /**
     * Read the file again with other columns.
     */
    public function update(User $user, SapImport $sapImport): bool
    {
        return $this->create($user) && ! $sapImport->hasDecisions();
    }

    /**
     * What was used stays, as the record of where the values came from.
     */
    public function delete(User $user, SapImport $sapImport): bool
    {
        return $this->create($user) && $sapImport->status !== SapImportStatus::Saving && ! $sapImport->hasDecisions();
    }
}
