<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

class MonitoringPeriodPolicy
{
    /**
     * Open the closed months. Each page inside checks its own permission.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::ViewShipments)
            || $user->can(PermissionName::ViewReports);
    }

    /**
     * Close or reopen a month. It holds the containers of every branch.
     */
    public function close(User $user): bool
    {
        return $user->can(PermissionName::ManageShipments)
            && $user->can(PermissionName::ViewAllBranches);
    }
}
