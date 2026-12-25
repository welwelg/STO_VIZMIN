<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class StoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::ViewShipments);
    }

    /**
     * An STO of another branch looks as if it does not exist.
     */
    public function view(User $user, Sto $sto): Response
    {
        return $user->can(PermissionName::ViewShipments) && $sto->isVisibleTo($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::ManageStos);
    }

    /**
     * Someone with only one of these two permissions changes only that part.
     */
    public function update(User $user, Sto $sto): Response
    {
        return $this->whenVisible($user, $sto, $user->canAny([
            PermissionName::ManageStos,
            PermissionName::EditCriticalRdd,
        ]));
    }

    public function delete(User $user, Sto $sto): Response
    {
        return $this->whenVisible($user, $sto, $user->can(PermissionName::ManageStos));
    }

    private function whenVisible(User $user, Sto $sto, bool $allowed): Response
    {
        $view = $this->view($user, $sto);

        if ($view->denied()) {
            return $view;
        }

        return $allowed ? Response::allow() : Response::deny();
    }
}
