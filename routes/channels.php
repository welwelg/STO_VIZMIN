<?php

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// The same branch rule as App\Concerns\LimitedToBranch.
Broadcast::channel('shipments', fn (User $user): bool => $user->can(PermissionName::ViewShipments)
    && $user->can(PermissionName::ViewAllBranches));

Broadcast::channel('shipments.branch.{branchId}', fn (User $user, string $branchId): bool => $user->can(PermissionName::ViewShipments)
    && (string) $user->branch_id === $branchId);
